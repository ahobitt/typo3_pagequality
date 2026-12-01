<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analytics;

use Ahobitt\PageQuality\Analytics\Model\MetricsTarget;
use Ahobitt\PageQuality\Analytics\Model\PageMetrics;
use Ahobitt\PageQuality\Analytics\Model\Period;
use Ahobitt\PageQuality\Analytics\Model\ProviderMetrics;
use Ahobitt\PageQuality\Analytics\Model\ProviderResult;
use Ahobitt\PageQuality\Enum\ProviderStatus;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;

/**
 * Asks every provider about every page and assembles the answers per page.
 *
 * Providers are handled independently of each other: if Search Console is
 * down, the Matomo numbers are still collected and stored, and Search Console
 * is marked as unavailable for exactly those pages. A provider that throws
 * despite its contract is caught here as a second line of defence.
 */
final class MetricsCollector implements LoggerAwareInterface
{
    use LoggerAwareTrait;

    /**
     * @param iterable<AnalyticsProviderInterface> $providers
     */
    public function __construct(
        private readonly iterable $providers,
        private readonly UrlNormalizer $normalizer,
    ) {}

    /**
     * @param list<MetricsTarget> $targets
     * @param list<string>|null $providerIdentifiers Null for all providers
     * @return list<PageMetrics>
     */
    public function collect(array $targets, Period $period, ?array $providerIdentifiers = null, int $now = 0): array
    {
        $answers = [];

        foreach ($this->providers as $provider) {
            $identifier = $provider->getIdentifier();

            if ($providerIdentifiers !== null && !in_array($identifier, $providerIdentifiers, true)) {
                continue;
            }

            if (!$provider->isEnabled()) {
                $answers[$identifier] = null;

                continue;
            }

            $urls = array_values(array_unique(array_map(
                static fn(MetricsTarget $target): string => $provider->selectUrl($target->urls),
                $targets,
            )));

            $current = $this->fetchSafely($provider, $urls, $period, includeDetails: true);

            // No point asking about the previous period when the current one
            // already failed - it would only fail the same way.
            $previous = $current->isSuccessful()
                ? $this->fetchSafely($provider, $urls, $period->previous(), includeDetails: false)
                : $current;

            $answers[$identifier] = ['provider' => $provider, 'current' => $current, 'previous' => $previous];
        }

        $collected = [];
        foreach ($targets as $target) {
            $providers = [];

            foreach ($answers as $identifier => $answer) {
                $providers[$identifier] = $answer === null
                    ? ProviderMetrics::disabled()
                    : $this->forTarget($answer['provider'], $answer['current'], $answer['previous'], $target, $now > 0 ? $now : time());
            }

            $collected[] = new PageMetrics(
                pageUid: $target->pageUid,
                languageId: $target->languageId,
                url: $target->urls->visitedUrl,
                period: $period,
                providers: $providers,
                fetchedAt: $now > 0 ? $now : time(),
                canonicalPointsElsewhere: $target->urls->canonicalPointsElsewhere,
            );
        }

        return $collected;
    }

    /**
     * Identifiers of the providers a run would actually ask: requested and
     * switched on. What "complete" is measured against.
     *
     * @param list<string>|null $requested Null for all
     * @return list<string>
     */
    public function activeProviderIdentifiers(?array $requested = null): array
    {
        $active = [];
        foreach ($this->providers as $provider) {
            if ($requested !== null && !in_array($provider->getIdentifier(), $requested, true)) {
                continue;
            }
            if ($provider->isEnabled()) {
                $active[] = $provider->getIdentifier();
            }
        }

        return $active;
    }

    private function forTarget(
        AnalyticsProviderInterface $provider,
        ProviderResult $current,
        ProviderResult $previous,
        MetricsTarget $target,
        int $now,
    ): ProviderMetrics {
        if (!$current->isSuccessful()) {
            return new ProviderMetrics(ProviderStatus::Error, error: $current->error, fetchedAt: $now);
        }

        $key = $this->normalizer->normalize($provider->selectUrl($target->urls));
        $values = $current->metricsByUrl[$key] ?? null;

        // The same rule as for the current period, applied to the comparison:
        // a page missing from a complete answer had nothing, a page missing
        // from a cut-off answer is unknown. Reading the second as zero turned
        // "no comparison possible" into "new".
        $previousValues = $previous->isSuccessful() ? ($previous->metricsByUrl[$key] ?? null) : null;
        $hasPrevious = $previous->isSuccessful() && ($previousValues !== null || $previous->complete);

        if ($values === null) {
            // A complete answer without this page: nobody saw it. An answer cut
            // off at a limit: it may lie beyond the cut.
            return new ProviderMetrics(
                $current->complete ? ProviderStatus::NoData : ProviderStatus::NotReturned,
                hasPrevious: $hasPrevious,
                fetchedAt: $now,
            );
        }

        return new ProviderMetrics(
            status: ProviderStatus::Ok,
            current: $values,
            previous: $previousValues ?? [],
            hasPrevious: $hasPrevious,
            extra: $current->extraByUrl[$key] ?? [],
            fetchedAt: $now,
        );
    }

    /**
     * @param list<string> $urls
     */
    private function fetchSafely(
        AnalyticsProviderInterface $provider,
        array $urls,
        Period $period,
        bool $includeDetails,
    ): ProviderResult {
        try {
            return $provider->fetch($urls, $period, $includeDetails);
        } catch (\Throwable $exception) {
            $this->logger?->warning('Analytics provider failed', [
                'provider' => $provider->getIdentifier(),
                'exception' => $exception->getMessage(),
            ]);

            return ProviderResult::failure(sprintf(
                '%s failed unexpectedly (%s).',
                $provider->getIdentifier(),
                $exception::class,
            ));
        }
    }
}
