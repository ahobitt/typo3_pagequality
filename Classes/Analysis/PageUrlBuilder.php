<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analysis;

use Ahobitt\PageQuality\Exception\PageNotRenderableException;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\VisibilityAspect;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Routing\InvalidRouteArgumentsException;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * The frontend address of a page, resolvable even when the page is not public.
 *
 * The single place that builds page URLs. The quality analysis fetches from
 * it, and the metrics update looks pages up under it in the analytics
 * services - they must agree, or the numbers land on the wrong page.
 *
 * The router loads the page record to build its slug, and with the ordinary
 * frontend context it cannot load a hidden or scheduled one. It would then fall
 * back to the site root - which answers 200, so the preview fallback would
 * never trigger and the homepage would be reported as the hidden page. The core
 * preview builder takes the same precaution.
 */
final readonly class PageUrlBuilder
{
    public function __construct(
        private SiteFinder $siteFinder,
        private Context $context,
    ) {}

    /**
     * @throws PageNotRenderableException
     */
    public function build(int $pageUid, int $languageId): string
    {
        try {
            $site = $this->siteFinder->getSiteByPageId($pageUid);
            $language = $site->getLanguageById($languageId);

            $routingContext = clone $this->context;
            $routingContext->setAspect('visibility', new VisibilityAspect(
                includeHiddenPages: true,
                includeScheduledRecords: true,
            ));

            return (string)$site->getRouter($routingContext)
                ->generateUri($pageUid, ['_language' => $language]);
        } catch (SiteNotFoundException | InvalidRouteArgumentsException | \InvalidArgumentException $exception) {
            throw new PageNotRenderableException(
                sprintf('No route resolves page %d: %s', $pageUid, $exception->getMessage()),
                1758100002,
                $exception,
            );
        }
    }
}
