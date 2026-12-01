<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Backend;

use Ahobitt\PageQuality\Analytics\AnalyticsInsightService;
use Ahobitt\PageQuality\Analytics\Matomo\MatomoProvider;
use Ahobitt\PageQuality\Analytics\Model\DisplayFormat;
use Ahobitt\PageQuality\Analytics\Model\PageMetrics;
use Ahobitt\PageQuality\Analytics\Model\ProviderMetrics;
use Ahobitt\PageQuality\Analytics\SearchConsole\SearchConsoleProvider;
use Ahobitt\PageQuality\Analytics\TrendCalculator;
use Ahobitt\PageQuality\Enum\ProviderStatus;
use Ahobitt\PageQuality\Model\PageReport;

/**
 * Prepares stored metrics for the templates.
 *
 * Numbers arrive formatted, wording arrives as translation keys: Fluid only
 * places things, it computes nothing. Free of TYPO3 services, so what editors
 * see - with data, without, after a provider failure - is tested directly.
 *
 * Trends carry a direction for the arrow, but no judgement: fewer page views
 * are not bad in themselves. Judging stays with the quality scores.
 */
final readonly class MetricsPresenter
{
    private const LANGUAGE_FILE = 'LLL:EXT:ue_pagequality/Resources/Private/Language/locallang.xlf:';

    /**
     * Older than this, the scheduled update has probably stopped running.
     */
    private const STALE_AFTER_SECONDS = 3 * 86400;

    private const PROVIDER_ORDER = [MatomoProvider::IDENTIFIER, SearchConsoleProvider::IDENTIFIER];

    private const MINUS = "\u{2212}";

    public function __construct(
        private TrendCalculator $trends,
        private AnalyticsInsightService $insights,
    ) {}

    /**
     * @param list<string>|null $enabledProviders Providers switched on right
     *        now. A provider switched off today disappears today - not only
     *        after the next metrics run has stored a "disabled" status. That
     *        matters most for stored search terms. Null shows every stored one.
     * @return array<string, mixed>
     */
    public function present(
        ?PageMetrics $metrics,
        ?PageReport $report,
        bool $isKeyPage,
        DisplayFormat $format,
        int $now,
        ?array $enabledProviders = null,
    ): array {
        if ($metrics === null) {
            return ['available' => false];
        }

        $providers = [];
        $oldestFetch = PHP_INT_MAX;
        $stale = false;

        foreach (self::PROVIDER_ORDER as $identifier) {
            $providerMetrics = $metrics->get($identifier);

            if ($providerMetrics === null
                || $providerMetrics->status === ProviderStatus::Disabled
                || ($enabledProviders !== null && !in_array($identifier, $enabledProviders, true))
            ) {
                continue;
            }

            // Rows written before per-provider timestamps existed fall back to the row's.
            $fetchedAt = $providerMetrics->fetchedAt > 0 ? $providerMetrics->fetchedAt : $metrics->fetchedAt;
            $providerStale = $now - $fetchedAt > self::STALE_AFTER_SECONDS;

            $providers[] = $this->presentProvider($identifier, $providerMetrics, $format)
                + ['fetchedAt' => date($format->dateFormat . ' H:i', $fetchedAt), 'stale' => $providerStale];

            $oldestFetch = min($oldestFetch, $fetchedAt);
            $stale = $stale || $providerStale;
        }

        if ($providers === []) {
            return ['available' => false];
        }

        $identifiers = array_column($providers, 'identifier');

        return [
            'available' => true,
            'periodStart' => $metrics->period->start->format($format->dateFormat),
            'periodEnd' => $metrics->period->end->format($format->dateFormat),
            // The least fresh part: "last updated" must not claim more than is true.
            'fetchedAt' => date($format->dateFormat . ' H:i', $oldestFetch),
            'stale' => $stale,
            'hasMatomo' => in_array(MatomoProvider::IDENTIFIER, $identifiers, true),
            'hasSearchConsole' => in_array(SearchConsoleProvider::IDENTIFIER, $identifiers, true),
            'providers' => $providers,
            'insights' => array_map(
                static fn($insight): array => [
                    'key' => self::LANGUAGE_FILE . 'insight.' . $insight->identifier,
                    'arguments' => $insight->arguments,
                ],
                // Only from the providers shown. The display filtered switched
                // off providers, but the hints were still derived from the full
                // row - so stored Search Console figures kept producing Google
                // hints after Search Console had been switched off.
                $this->insights->derive($this->onlyVisible($metrics, $identifiers), $report, $isKeyPage),
            ),
        ];
    }

    /**
     * @param list<string> $identifiers
     */
    private function onlyVisible(PageMetrics $metrics, array $identifiers): PageMetrics
    {
        return new PageMetrics(
            pageUid: $metrics->pageUid,
            languageId: $metrics->languageId,
            url: $metrics->url,
            period: $metrics->period,
            providers: array_intersect_key($metrics->providers, array_flip($identifiers)),
            fetchedAt: $metrics->fetchedAt,
            canonicalPointsElsewhere: $metrics->canonicalPointsElsewhere,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function presentProvider(string $identifier, ProviderMetrics $metrics, DisplayFormat $format): array
    {
        $presented = [
            'identifier' => $identifier,
            'labelKey' => self::LANGUAGE_FILE . 'provider.' . $identifier,
            'status' => $metrics->status->value,
            'error' => $metrics->error,
            'figures' => [],
            'queries' => [],
        ];

        if ($metrics->status !== ProviderStatus::Ok) {
            return $presented;
        }

        $presented['figures'] = $identifier === MatomoProvider::IDENTIFIER
            ? $this->matomoFigures($metrics, $format)
            : $this->searchFigures($metrics, $format);

        if ($identifier === SearchConsoleProvider::IDENTIFIER) {
            $presented['queries'] = array_map(
                fn(array $query): array => [
                    'query' => (string)($query['query'] ?? ''),
                    'clicks' => $this->integer((int)($query['clicks'] ?? 0), $format),
                    'impressions' => $this->integer((int)($query['impressions'] ?? 0), $format),
                    'ctr' => $this->percent((float)($query['ctr'] ?? 0), $format),
                    'position' => $this->decimal((float)($query['position'] ?? 0), 1, $format),
                ],
                $metrics->extra,
            );
        }

        return $presented;
    }

    /**
     * Only figures that do not depend on recognising visitors.
     *
     * @return list<array<string, mixed>>
     */
    private function matomoFigures(ProviderMetrics $metrics, DisplayFormat $format): array
    {
        return [
            $this->figure(
                'pageviews',
                $this->integer((int)$metrics->value('pageviews'), $format),
                $this->percentTrend($metrics, 'pageviews')
            ),
            $this->figure(
                'entries',
                $this->integer((int)$metrics->value('entries'), $format),
                $this->percentTrend($metrics, 'entries')
            ),
            $this->figure(
                'avgTime',
                $this->duration((int)$metrics->value('avgTime')),
                $this->percentTrend($metrics, 'avgTime')
            ),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function searchFigures(ProviderMetrics $metrics, DisplayFormat $format): array
    {
        return [
            $this->figure(
                'impressions',
                $this->integer((int)$metrics->value('impressions'), $format),
                $this->percentTrend($metrics, 'impressions')
            ),
            $this->figure(
                'clicks',
                $this->integer((int)$metrics->value('clicks'), $format),
                $this->percentTrend($metrics, 'clicks')
            ),
            $this->figure(
                'ctr',
                $this->percent((float)$metrics->value('ctr'), $format),
                $this->pointsTrend($metrics, $format)
            ),
            $this->figure(
                'position',
                $this->decimal((float)$metrics->value('position'), 1, $format),
                $this->positionTrend($metrics, $format)
            ),
        ];
    }

    /**
     * @param array<string, mixed>|null $trend
     * @return array<string, mixed>
     */
    private function figure(string $name, string $value, ?array $trend): array
    {
        return ['labelKey' => self::LANGUAGE_FILE . 'figure.' . $name, 'value' => $value, 'trend' => $trend];
    }

    /**
     * @return array<string, mixed>|null Null when the previous period is unknown
     */
    private function percentTrend(ProviderMetrics $metrics, string $key): ?array
    {
        if (!$metrics->hasPrevious) {
            return null;
        }

        $change = $this->trends->percentChange((float)$metrics->value($key), (float)$metrics->previousValue($key));

        if ($change === null) {
            return $this->trend('new', [], 'new');
        }

        $rounded = (int)round($change);
        if ($rounded === 0) {
            return $this->trend('unchanged', [], 'flat');
        }

        return $this->trend('percent', [$this->signed((string)abs($rounded), $rounded)], $rounded > 0 ? 'up' : 'down');
    }

    /**
     * Rates change in percentage points; "+50 %" for 2 % to 3 % would mislead.
     *
     * @return array<string, mixed>|null
     */
    private function pointsTrend(ProviderMetrics $metrics, DisplayFormat $format): ?array
    {
        if (!$metrics->hasPrevious) {
            return null;
        }

        $change = round($this->trends->pointChange((float)$metrics->value('ctr'), (float)$metrics->previousValue('ctr')), 1);
        if (abs($change) < 0.05) {
            return $this->trend('unchanged', [], 'flat');
        }

        return $this->trend(
            'points',
            [$this->signed($this->decimal(abs($change), 1, $format), $change)],
            $change > 0 ? 'up' : 'down',
        );
    }

    /**
     * A smaller position is better, so "up" here means the number fell.
     *
     * @return array<string, mixed>|null
     */
    private function positionTrend(ProviderMetrics $metrics, DisplayFormat $format): ?array
    {
        if (!$metrics->hasPrevious) {
            return null;
        }

        $change = $this->trends->positionChange((float)$metrics->value('position'), (float)$metrics->previousValue('position'));
        if ($change === null) {
            return null;
        }

        $change = round($change, 1);
        if (abs($change) < 0.05) {
            return $this->trend('unchanged', [], 'flat');
        }

        return $change > 0
            ? $this->trend('positionBetter', [$this->decimal($change, 1, $format)], 'up')
            : $this->trend('positionWorse', [$this->decimal(abs($change), 1, $format)], 'down');
    }

    /**
     * @param list<string> $arguments
     * @return array<string, mixed>
     */
    private function trend(string $kind, array $arguments, string $direction): array
    {
        return ['key' => self::LANGUAGE_FILE . 'trend.' . $kind, 'arguments' => $arguments, 'direction' => $direction];
    }

    private function signed(string $absolute, float|int $value): string
    {
        return ($value > 0 ? '+' : self::MINUS) . $absolute;
    }

    private function integer(int $value, DisplayFormat $format): string
    {
        return number_format($value, 0, $format->decimalSeparator, $format->thousandsSeparator);
    }

    private function decimal(float $value, int $decimals, DisplayFormat $format): string
    {
        return number_format($value, $decimals, $format->decimalSeparator, $format->thousandsSeparator);
    }

    private function percent(float $ratio, DisplayFormat $format): string
    {
        return $this->decimal($ratio * 100, 1, $format) . ' %';
    }

    private function duration(int $seconds): string
    {
        if ($seconds >= 3600) {
            return sprintf('%d:%02d:%02d h', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
        }

        return sprintf('%d:%02d min', intdiv($seconds, 60), $seconds % 60);
    }
}
