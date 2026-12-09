<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analysis;

use Ahobitt\PageQuality\Exception\PageNotRenderableException;
use Ahobitt\PageQuality\Model\AnalysisContext;
use Ahobitt\PageQuality\Model\HtmlDocument;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\UriInterface;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Builds the analysis context by fetching the rendered frontend of a page.
 */
final readonly class PageDocumentFactory implements PageDocumentFactoryInterface
{
    private const DEFAULT_TIMEOUT = 15;

    /**
     * Status codes that mean "not publicly visible" rather than "broken".
     */
    private const PREVIEW_WORTHY_STATUS = [401, 403, 404];

    private const MAXIMUM_REDIRECTS = 3;

    public const STRATEGY_PUBLIC = 'public';
    public const STRATEGY_PREVIEW = 'preview';
    public const STRATEGY_FOLLOW_REDIRECT = 'followRedirect';

    public function __construct(
        private RequestFactory $requestFactory,
        private SiteFinder $siteFinder,
        private ConnectionPool $connectionPool,
        private ExtensionConfiguration $extensionConfiguration,
        private PreviewTokenService $previewTokenService,
        private PageChangeTimestampService $changeTimestampService,
        private PageUrlBuilder $pageUrlBuilder,
        private AnalysablePageType $analysablePageType,
    ) {}

    /**
     * @throws PageNotRenderableException
     */
    public function createContext(int $pageUid, int $languageId = 0): AnalysisContext
    {
        $pageRecord = $this->fetchPageRecord($pageUid, $languageId);
        if ($pageRecord === null) {
            throw new PageNotRenderableException(
                sprintf('Page %d does not exist in language %d.', $pageUid, $languageId),
                1758100001,
            );
        }

        // Shortcuts, mount points and links to external URLs answer with a
        // redirect; folders and spacers render nothing. None of them has
        // content of its own to assess, and a link to an external URL would
        // make this server fetch whatever address an editor typed in.
        $doktype = (int)($pageRecord['doktype'] ?? 0);
        if (!$this->analysablePageType->isAnalysable($doktype)) {
            throw new PageNotRenderableException(
                sprintf(
                    'Page %d has page type %d, which is not analysed. A custom page type that renders like a standard page can be added in the extension configuration (analysis.additionalPageTypes).',
                    $pageUid,
                    $doktype,
                ),
                1758100005,
            );
        }

        $url = $this->pageUrlBuilder->build($pageUid, $languageId);
        $expectedLanguageTag = $this->resolveExpectedLanguageTag($pageUid, $languageId);

        // Read before rendering, not after. Taken afterwards, an edit made
        // during the request would be stamped onto a report describing the
        // markup from before it - and the report would look current.
        $contentTimestamp = $this->changeTimestampService->resolve($pageUid, $languageId);

        $timings = [];
        [$response, $renderedFromPreview] = $this->fetch($url, $pageUid, $languageId, $timings);

        if ($response->getStatusCode() !== 200) {
            throw new PageNotRenderableException(
                sprintf('Requesting %s returned HTTP %d.', $url, $response->getStatusCode()),
                1758100004,
            );
        }

        return new AnalysisContext(
            pageUid: $pageUid,
            languageId: $languageId,
            pageRecord: $pageRecord,
            document: HtmlDocument::fromHtml((string)$response->getBody()),
            url: $url,
            renderedFromPreview: $renderedFromPreview,
            contentTimestamp: $contentTimestamp,
            expectedLanguageTag: $expectedLanguageTag,
            fetchTimings: $timings,
        );
    }

    /**
     * Fetches the page, preferring the public response and falling back to a
     * preview render.
     *
     * Redirects are not followed on the first attempt. TYPO3 can answer an
     * access error with a RedirectLoginErrorHandler, which sends an anonymous
     * visitor to the login page - following that silently would produce a
     * formally valid 200 and a quality report describing the login form
     * instead of the page. A redirect is therefore treated like a 403 first,
     * and only followed once the preview render has also declined to deliver
     * the page itself.
     *
     * @param list<array{kind: string, status: int, ms: int}> $timings Filled with one entry per request
     * @return array{0: ResponseInterface, 1: bool}
     * @throws PageNotRenderableException
     */
    private function fetch(string $url, int $pageUid, int $languageId, array &$timings): array
    {
        $response = $this->timedRequest('public', $url, false, $timings);
        $publicStatus = $response->getStatusCode();

        if (!$this->needsPreview($publicStatus)) {
            return [$response, false];
        }

        // Covers hidden pages, start and end times, access restrictions, a
        // parent hidden with "extend to subpages" - and the login redirect.
        $previewResponse = $this->timedRequest(
            'preview',
            $this->withPreviewToken($url, $pageUid, $languageId),
            false,
            $timings,
        );

        $strategy = $this->decideStrategy(
            $publicStatus,
            $previewResponse->getStatusCode(),
            $this->normaliseLocation($response->getHeaderLine('Location')),
            $this->normaliseLocation($previewResponse->getHeaderLine('Location')),
        );

        return match ($strategy) {
            self::STRATEGY_FOLLOW_REDIRECT => [$this->timedRequest('redirect', $url, true, $timings), false],
            self::STRATEGY_PUBLIC => [$response, false],
            default => [$previewResponse, true],
        };
    }

    /**
     * Which of the two responses describes the page.
     *
     * Pure, so the rule can be tested exhaustively without any HTTP at all.
     *
     * @return self::STRATEGY_*
     */
    private function decideStrategy(
        int $publicStatus,
        int $previewStatus,
        string $publicLocation,
        string $previewLocation,
    ): string {
        if ($previewStatus === 200) {
            return self::STRATEGY_PREVIEW;
        }

        // Matching status codes are not enough: a public login redirect and a
        // preview slash redirect are both 3xx while pointing at entirely
        // different documents. Only when both sides send the visitor to the
        // same place is this an ordinary canonical or trailing slash rule that
        // may be followed without a token.
        if ($this->isRedirect($publicStatus)
            && $this->isRedirect($previewStatus)
            && $publicLocation !== ''
            && $publicLocation === $previewLocation
        ) {
            return self::STRATEGY_FOLLOW_REDIRECT;
        }

        return self::STRATEGY_PREVIEW;
    }

    /**
     * Comparable form of a Location header.
     *
     * Scheme and trailing slash are dropped so the same target compares equal,
     * and the preview parameter is removed because the preview request carries
     * it into its own redirect.
     */
    private function normaliseLocation(string $location): string
    {
        $location = trim($location);
        if ($location === '') {
            return '';
        }

        $parts = parse_url($location);
        if ($parts === false) {
            return $location;
        }

        $queryParameters = [];
        parse_str($parts['query'] ?? '', $queryParameters);
        unset($queryParameters[PreviewTokenService::QUERY_PARAMETER]);
        ksort($queryParameters);

        return strtolower($parts['host'] ?? '')
            . '/' . trim($parts['path'] ?? '', '/')
            . ($queryParameters === [] ? '' : '?' . http_build_query($queryParameters));
    }

    private function needsPreview(int $status): bool
    {
        return in_array($status, self::PREVIEW_WORTHY_STATUS, true) || $this->isRedirect($status);
    }

    private function isRedirect(int $status): bool
    {
        return $status >= 300 && $status < 400;
    }

    private function withPreviewToken(string $url, int $pageUid, int $languageId): string
    {
        $separator = str_contains($url, '?') ? '&' : '?';

        return $url . $separator . PreviewTokenService::QUERY_PARAMETER . '='
            . rawurlencode($this->previewTokenService->createToken($pageUid, $languageId, $url));
    }

    /**
     * The language the site configuration promises for this page, so the check
     * can compare it with what the document actually declares.
     */
    private function resolveExpectedLanguageTag(int $pageUid, int $languageId): string
    {
        try {
            $language = $this->siteFinder->getSiteByPageId($pageUid)->getLanguageById($languageId);
        } catch (SiteNotFoundException | \InvalidArgumentException) {
            return '';
        }

        $hreflang = trim($language->getHreflang());
        if ($hreflang !== '') {
            return $hreflang;
        }

        return trim($language->getLocale()->getLanguageCode());
    }

    /**
     * @param list<array{kind: string, status: int, ms: int}> $timings
     * @throws PageNotRenderableException
     */
    private function timedRequest(string $kind, string $url, bool $followRedirects, array &$timings): ResponseInterface
    {
        $started = hrtime(true);
        $status = 0;

        try {
            $response = $this->request($url, $followRedirects);
            $status = $response->getStatusCode();

            return $response;
        } finally {
            $timings[] = ['kind' => $kind, 'status' => $status, 'ms' => (int)round((hrtime(true) - $started) / 1e6)];
        }
    }

    /**
     * @throws PageNotRenderableException
     */
    private function request(string $url, bool $followRedirects = true): ResponseInterface
    {
        try {
            return $this->requestFactory->request($url, 'GET', [
                'timeout' => $this->getTimeout(),
                'allow_redirects' => $followRedirects
                    ? [
                        'max' => self::MAXIMUM_REDIRECTS,
                        'protocols' => ['http', 'https'],
                        // Called before each redirect is followed; throwing
                        // here stops the request before it is sent.
                        'on_redirect' => $this->createRedirectGuard($url),
                    ]
                    : false,
                'http_errors' => false,
                'headers' => [
                    'User-Agent' => 'TYPO3 Page Quality Assistant',
                ],
            ]);
        } catch (\Throwable $exception) {
            throw new PageNotRenderableException(
                sprintf('Could not request %s: %s', $url, $exception->getMessage()),
                1758100003,
                $exception,
            );
        }
    }

    /**
     * Refuses redirects that leave the configured sites.
     *
     * The address the analysis starts from always comes from the site
     * configuration. Where a redirect leads, however, is decided by whoever
     * edits a redirect record or a page - following it anywhere would let them
     * make this server fetch an address of their choice, inside its own
     * network included, and read parts of the answer in the report.
     *
     * @return \Closure(RequestInterface, ResponseInterface, UriInterface): void
     */
    private function createRedirectGuard(string $url): \Closure
    {
        $policy = new RedirectTargetPolicy([$url, ...$this->collectSiteBases()]);

        return static function (RequestInterface $request, ResponseInterface $response, UriInterface $target) use ($policy): void {
            if (!$policy->allows((string)$target)) {
                throw new PageNotRenderableException(
                    sprintf('The page redirects to %s, which is outside the configured sites. Such redirects are not followed.', (string)$target),
                    1758100006,
                );
            }
        };
    }

    /**
     * Base URLs of every site and site language, so a redirect from one site
     * to another stays possible.
     *
     * @return list<string>
     */
    private function collectSiteBases(): array
    {
        $bases = [];

        try {
            foreach ($this->siteFinder->getAllSites() as $site) {
                $bases[] = (string)$site->getBase();
                foreach ($site->getLanguages() as $language) {
                    $bases[] = (string)$language->getBase();
                }
            }
        } catch (\Throwable) {
            // Without the list only the page's own host remains allowed, which
            // is the safe side to fail on.
            return [];
        }

        return $bases;
    }

    private function getTimeout(): int
    {
        try {
            $value = $this->extensionConfiguration->get('ue_pagequality', 'analysis/requestTimeout');
        } catch (\Throwable) {
            return self::DEFAULT_TIMEOUT;
        }

        return is_numeric($value) && (int)$value > 0 ? (int)$value : self::DEFAULT_TIMEOUT;
    }

    /**
     * Returns the record in the requested language, falling back to the default
     * language record. Hidden pages are included on purpose: editors need to be
     * able to check a page before it goes live.
     *
     * @return array<string, mixed>|null
     */
    private function fetchPageRecord(int $pageUid, int $languageId): ?array
    {
        $defaultRecord = $this->selectPage([['uid', $pageUid]]);

        if ($defaultRecord === null || $languageId === 0) {
            return $defaultRecord;
        }

        $translation = $this->selectPage([
            ['l10n_parent', $pageUid],
            ['sys_language_uid', $languageId],
        ]);

        return $translation ?? $defaultRecord;
    }

    /**
     * @param list<array{0: string, 1: int}> $conditions
     * @return array<string, mixed>|null
     */
    private function selectPage(array $conditions): ?array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()
            ->removeAll()
            ->add(GeneralUtility::makeInstance(DeletedRestriction::class));

        $queryBuilder->select('*')->from('pages');
        foreach ($conditions as [$field, $value]) {
            $queryBuilder->andWhere(
                $queryBuilder->expr()->eq(
                    $field,
                    $queryBuilder->createNamedParameter($value, Connection::PARAM_INT),
                ),
            );
        }

        $record = $queryBuilder->setMaxResults(1)->executeQuery()->fetchAssociative();

        return $record === false ? null : $record;
    }
}
