<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analytics;

use Ahobitt\PageQuality\Analysis\PageChangeTimestampService;
use Ahobitt\PageQuality\Analysis\PageUrlBuilder;
use Ahobitt\PageQuality\Analytics\Model\MetricsUrls;
use Ahobitt\PageQuality\Domain\Repository\AnalysisResultRepository;
use Ahobitt\PageQuality\Exception\PageNotRenderableException;

/**
 * The addresses of a page, taken from its last quality analysis.
 *
 * The analysis has already rendered the page and stored both the address it
 * fetched and the canonical it found. Reusing those keeps the metrics update
 * cheap - no page is rendered again - and guarantees both parts of the
 * extension talk about the same URL. Pages never analysed fall back to the
 * router, through the same builder the analysis uses.
 */
final readonly class MetricsUrlResolver
{
    public function __construct(
        private AnalysisResultRepository $analysisResults,
        private PageUrlBuilder $pageUrlBuilder,
        private MetricsUrlDecider $decider,
        private PageChangeTimestampService $changeTimestampService,
    ) {}

    public function resolve(int $pageUid, int $languageId): ?MetricsUrls
    {
        $record = $this->analysisResults->findByPage($pageUid, $languageId) ?? [];

        $resolved = '';
        $canonical = '';

        // A stored address is only trusted while the report describes the page
        // as it is. After a slug change whose analysis then failed, the old
        // report still names the old address - and the figures of the old URL
        // would land on the page under its new one.
        if ($this->isStoredReportCurrent($record, $this->changeTimestampService->resolve($pageUid, $languageId))) {
            $resolved = (string)$record['resolved_url'];
            $canonical = is_string($record['canonical_url'] ?? null) ? $record['canonical_url'] : '';
        }

        if ($resolved === '') {
            try {
                $resolved = $this->pageUrlBuilder->build($pageUid, $languageId);
            } catch (PageNotRenderableException) {
                return null;
            }
            // Without a current analysis there is no rendered canonical to consult.
            $canonical = '';
        }

        return $this->decider->decide($resolved, $canonical);
    }

    /**
     * @param array<string, mixed> $record
     */
    public function isStoredReportCurrent(array $record, int $pageChangedAt): bool
    {
        if (!is_string($record['resolved_url'] ?? null) || $record['resolved_url'] === '') {
            return false;
        }

        return (int)($record['page_tstamp'] ?? 0) >= $pageChangedAt;
    }
}
