<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Backend\EventListener;

use Ahobitt\PageQuality\Analysis\AnalysablePageType;
use Ahobitt\PageQuality\Analysis\PageChangeTimestampService;
use Ahobitt\PageQuality\Backend\BackendUserProvider;
use Ahobitt\PageQuality\Backend\PageAccessService;
use Ahobitt\PageQuality\Backend\PerformanceLoader;
use Ahobitt\PageQuality\Backend\ReportPresenter;
use Ahobitt\PageQuality\Domain\Repository\AnalysisResultRepository;
use Ahobitt\PageQuality\Model\PageReport;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use TYPO3\CMS\Backend\Context\PageContext;
use TYPO3\CMS\Backend\Controller\Event\ModifyPageLayoutContentEvent;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\View\ViewFactoryData;
use TYPO3\CMS\Core\View\ViewFactoryInterface;

/**
 * Puts a compact quality panel above the content elements in the page module.
 *
 * This is where editors already are. A separate module gets opened once and
 * then forgotten, which is the main reason quality tooling stops being used.
 *
 * The panel never analyses on its own: rendering it would otherwise fire an
 * HTTP request against the frontend on every single page module load. It shows
 * the stored report, says so when that report is outdated, and offers a button
 * when there is none yet.
 *
 * Whatever goes wrong in here - a table that does not exist yet because
 * extension:setup has not run after an update, a damaged row - is logged and
 * the panel left out. The page module belongs to every editor; a quality panel
 * must never take it down.
 */
#[AsEventListener(identifier: 'ue-pagequality/page-module-panel')]
final class AddQualityPanelToPageModule implements LoggerAwareInterface
{
    use LoggerAwareTrait;

    private const MODULE_IDENTIFIER = 'content_pagequality';

    private const LANGUAGE_FILE = 'EXT:ue_pagequality/Resources/Private/Language/locallang.xlf';

    public function __construct(
        private readonly AnalysisResultRepository $repository,
        private readonly PageChangeTimestampService $changeTimestampService,
        private readonly ReportPresenter $presenter,
        private readonly PageAccessService $pageAccessService,
        private readonly BackendUserProvider $backendUserProvider,
        private readonly ViewFactoryInterface $viewFactory,
        private readonly UriBuilder $uriBuilder,
        private readonly PageRenderer $pageRenderer,
        private readonly SiteFinder $siteFinder,
        private readonly ConnectionPool $connectionPool,
        private readonly PerformanceLoader $performanceLoader,
        private readonly AnalysablePageType $analysablePageType,
    ) {}

    public function __invoke(ModifyPageLayoutContentEvent $event): void
    {
        try {
            $panel = $this->buildPanel($event->getRequest());
        } catch (\Throwable $exception) {
            $this->logger?->error('The page quality panel could not be rendered.', ['exception' => $exception]);

            return;
        }

        if ($panel !== null) {
            $event->addHeaderContent($panel);
        }
    }

    /**
     * @return string|null The panel markup, or null where no panel belongs
     */
    private function buildPanel(ServerRequestInterface $request): ?string
    {
        $target = $this->resolvePageAndLanguage($request);
        if ($target === null || $target['pageUid'] <= 0) {
            return null;
        }

        $backendUser = $this->backendUserProvider->resolve($request);
        if ($backendUser === null) {
            return null;
        }

        // The analysis renders the live frontend, not a workspace draft. In a
        // workspace the panel would report a good score for content the editor
        // is not even looking at, so it stays away until workspace preview is
        // actually supported.
        if (!$this->backendUserProvider->isInLiveWorkspace($backendUser)) {
            return null;
        }

        if (!$this->pageAccessService->isAccessible($backendUser, $target['pageUid'], $target['languageId'])) {
            return null;
        }

        // Folders, shortcuts, links and the like are never analysed, so a
        // panel offering to do it would only lead to an error message.
        if (!$this->analysablePageType->isAnalysable($this->fetchDoktype($target['pageUid']))) {
            return null;
        }

        return $this->renderPanel(
            $request,
            $target['pageUid'],
            $target['languageId'],
            $target['comparingLanguages'],
        );
    }

    /**
     * The page and language the editor is actually looking at.
     *
     * The page module manages its language selection through the PageContext
     * and sends "languages[]", not "language" - reading the query parameter
     * directly would always report on the default language, whatever the editor
     * has switched to.
     *
     * The query parameters remain as a fallback, and any failure inside the
     * PageContext is swallowed: a quality panel must never take the page module
     * down with it.
     *
     * getPrimaryLanguageId() answers 0 both for "default language" and for
     * "several languages selected at once", so the comparison view is asked
     * for separately: a score labelled German while the editor compares
     * English and French would be worse than no score.
     *
     * @return array{pageUid: int, languageId: int, comparingLanguages: bool}|null
     */
    private function resolvePageAndLanguage(ServerRequestInterface $request): ?array
    {
        $pageContext = $request->getAttribute('pageContext');

        if ($pageContext instanceof PageContext) {
            try {
                if (!$pageContext->isAccessible()) {
                    return null;
                }

                return [
                    'pageUid' => (int)$pageContext->pageId,
                    'languageId' => (int)$pageContext->getPrimaryLanguageId(),
                    'comparingLanguages' => $pageContext->hasMultipleLanguagesSelected(),
                ];
            } catch (\Throwable) {
                // Fall through to the query parameters below.
            }
        }

        $queryParameters = $request->getQueryParams();
        $languages = $queryParameters['languages'] ?? null;

        $languageId = is_array($languages) && $languages !== []
            ? (int)reset($languages)
            : (int)($queryParameters['language'] ?? 0);

        return [
            'pageUid' => (int)($queryParameters['id'] ?? 0),
            'languageId' => $languageId,
            'comparingLanguages' => is_array($languages) && count($languages) > 1,
        ];
    }

    private function renderPanel(
        ServerRequestInterface $request,
        int $pageUid,
        int $languageId,
        bool $comparingLanguages,
    ): string {
        $storedRecord = $comparingLanguages ? null : $this->repository->findByPage($pageUid, $languageId);
        $moduleUri = $this->buildModuleUri($pageUid, $languageId);

        $variables = [
            'pageUid' => $pageUid,
            'languageId' => $languageId,
            'moduleUri' => $moduleUri,
            'analyseUri' => $this->buildModuleUri($pageUid, $languageId, analyse: true),
            'comparingLanguages' => $comparingLanguages,
            // Named explicitly, because the panel reports on one language
            // version while the page module shows another selector right next
            // to it - and "0" is not necessarily German.
            'languageTitle' => $this->resolveLanguageTitle($pageUid, $languageId),
            // Read live rather than from the stored report: whether a page is a
            // key page is an editorial decision that can change at any time.
            'isCornerstone' => $this->isCornerstone($pageUid),
            'report' => null,
        ];

        if ($storedRecord !== null) {
            $report = PageReport::fromStoredRecord($storedRecord);
            $analysedAt = (int)($storedRecord['tstamp'] ?? 0);

            $variables['report'] = $this->presenter->present($report, $moduleUri);
            // Stored figures only; unfolding the panel never calls an API.
            $variables['performance'] = $this->performanceLoader->load($pageUid, $languageId, $report);
            $variables['analysedAtFormatted'] = $analysedAt > 0 ? BackendUtility::datetime($analysedAt) : '-';
            $variables['stale'] = $report->pageTimestamp
                < $this->changeTimestampService->resolve($pageUid, $languageId);
        }

        $this->pageRenderer->addCssFile('EXT:ue_pagequality/Resources/Public/Css/page-quality.css');
        $this->pageRenderer->addInlineLanguageLabelFile(self::LANGUAGE_FILE, 'js.');
        $this->pageRenderer->loadJavaScriptModule('@ahobitt/ue-pagequality/page-quality.js');

        $view = $this->viewFactory->create(new ViewFactoryData(
            templateRootPaths: ['EXT:ue_pagequality/Resources/Private/Templates/'],
            partialRootPaths: ['EXT:ue_pagequality/Resources/Private/Partials/'],
            request: $request,
        ));
        $view->assignMultiple($variables);

        return $view->render('PageQuality/Panel');
    }

    private function fetchDoktype(int $pageUid): int
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()
            ->removeAll()
            ->add(GeneralUtility::makeInstance(DeletedRestriction::class));

        return (int)$queryBuilder
            ->select('doktype')
            ->from('pages')
            ->where(
                $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($pageUid, Connection::PARAM_INT)),
            )
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchOne();
    }

    private function isCornerstone(int $pageUid): bool
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');

        $value = $queryBuilder
            ->select('tx_uepagequality_cornerstone')
            ->from('pages')
            ->where(
                $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($pageUid, Connection::PARAM_INT)),
            )
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchOne();

        return (int)$value === 1;
    }

    private function resolveLanguageTitle(int $pageUid, int $languageId): string
    {
        try {
            return $this->siteFinder->getSiteByPageId($pageUid)->getLanguageById($languageId)->getTitle();
        } catch (SiteNotFoundException | \InvalidArgumentException) {
            return '';
        }
    }

    private function buildModuleUri(int $pageUid, int $languageId, bool $analyse = false): string
    {
        $parameters = ['id' => $pageUid, 'language' => $languageId];

        if ($analyse) {
            $parameters['analyse'] = 1;
        }

        return (string)$this->uriBuilder->buildUriFromRoute(self::MODULE_IDENTIFIER, $parameters);
    }
}
