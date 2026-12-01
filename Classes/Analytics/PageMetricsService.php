<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analytics;

use Ahobitt\PageQuality\Analytics\Model\MetricsTarget;
use Ahobitt\PageQuality\Analytics\Model\MetricsUpdateSummary;
use Ahobitt\PageQuality\Analytics\Model\PageMetrics;
use Ahobitt\PageQuality\Analytics\Model\Period;
use Ahobitt\PageQuality\Domain\Repository\PageMetricsRepository;
use Ahobitt\PageQuality\Enum\ProviderStatus;

/**
 * Brings the stored metrics up to date: resolves addresses, determines the
 * period, asks the providers, stores the result.
 *
 * Only ever called from the command line. The backend reads stored rows and
 * never triggers a request to an external service - opening a page in the
 * backend must not depend on Google or Matomo being reachable.
 */
final readonly class PageMetricsService
{
    public function __construct(
        private MetricsUrlResolver $urlResolver,
        private MetricsCollector $collector,
        private PeriodCalculator $periodCalculator,
        private PageMetricsRepository $repository,
        private AnalyticsConfiguration $configuration,
        private CompletenessPolicy $completenessPolicy,
    ) {}

    /**
     * @param list<array{0: int, 1: int}> $pages Page uid and language id
     * @param list<string>|null $providerIdentifiers Null for all providers
     * @param bool $force Fetch again even where the period is already complete
     */
    public function update(array $pages, ?array $providerIdentifiers = null, bool $force = false): MetricsUpdateSummary
    {
        if (!$this->configuration->isEnabled()) {
            return new MetricsUpdateSummary(null, 0, 0, [], [], ['analytics.enabled is off.']);
        }

        $period = $this->periodCalculator->current();

        $expectedProviders = $this->collector->activeProviderIdentifiers($providerIdentifiers);
        if ($expectedProviders === []) {
            return new MetricsUpdateSummary($period, 0, 0, [], [], ['No analytics provider is enabled for this run.']);
        }

        $targets = [];
        $unresolved = [];
        $skipped = 0;

        foreach ($pages as [$pageUid, $languageId]) {
            if (!$force && $this->completenessPolicy->isComplete(
                $this->repository->findForPeriod($pageUid, $languageId, $period),
                $expectedProviders,
            )) {
                ++$skipped;

                continue;
            }

            $urls = $this->urlResolver->resolve($pageUid, $languageId);
            if ($urls === null) {
                $unresolved[] = sprintf('page %d, language %d: no route', $pageUid, $languageId);

                continue;
            }

            $targets[] = new MetricsTarget($pageUid, $languageId, $urls);
        }

        if ($targets === []) {
            return new MetricsUpdateSummary($period, 0, $skipped, [], $unresolved, []);
        }

        $collected = $this->collector->collect($targets, $period, $providerIdentifiers);

        foreach ($collected as $metrics) {
            $this->repository->save($metrics);
        }

        return new MetricsUpdateSummary(
            period: $period,
            saved: count($collected),
            skipped: $skipped,
            statusCounts: $this->countStatuses($collected),
            unresolved: $unresolved,
            errors: $this->collectErrors($collected),
        );
    }

    /**
     * Removes periods older than the configured retention. 0 keeps everything.
     *
     * @return array{0: int, 1: string} Rows removed, and the cut-off day
     */
    public function prune(?\DateTimeImmutable $today = null): array
    {
        $days = $this->configuration->getRetentionDays();
        if ($days <= 0) {
            return [0, ''];
        }

        $cutOff = ($today ?? new \DateTimeImmutable('today'))->modify(sprintf('-%d days', $days))->format('Y-m-d');

        return [$this->repository->deleteEndedBefore($cutOff), $cutOff];
    }

    /**
     * @param list<PageMetrics> $collected
     * @return array<string, array<string, int>>
     */
    private function countStatuses(array $collected): array
    {
        $counts = [];
        foreach ($collected as $metrics) {
            foreach ($metrics->providers as $identifier => $providerMetrics) {
                $status = $providerMetrics->status->value;
                $counts[$identifier][$status] = ($counts[$identifier][$status] ?? 0) + 1;
            }
        }

        return $counts;
    }

    /**
     * @param list<PageMetrics> $collected
     * @return list<string>
     */
    private function collectErrors(array $collected): array
    {
        $errors = [];
        foreach ($collected as $metrics) {
            foreach ($metrics->providers as $identifier => $providerMetrics) {
                if ($providerMetrics->status === ProviderStatus::Error) {
                    $errors[$identifier . ': ' . $providerMetrics->error] = true;
                }
            }
        }

        return array_keys($errors);
    }
}
