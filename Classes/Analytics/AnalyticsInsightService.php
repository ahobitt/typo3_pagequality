<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analytics;

use Ahobitt\PageQuality\Analytics\Matomo\MatomoProvider;
use Ahobitt\PageQuality\Analytics\Model\Insight;
use Ahobitt\PageQuality\Analytics\Model\PageMetrics;
use Ahobitt\PageQuality\Analytics\SearchConsole\SearchConsoleProvider;
use Ahobitt\PageQuality\Enum\Dimension;
use Ahobitt\PageQuality\Enum\ProviderStatus;
use Ahobitt\PageQuality\Model\PageReport;

/**
 * Simple, explainable hints where the numbers suggest an editorial lever.
 *
 * Deliberately not a score. Each rule states one observation and one thing to
 * look at, and says nothing about whether the page is good: a page few people
 * visit may simply cover a rare topic well.
 *
 * Rules only ever use figures that were actually fetched. A provider that
 * failed yields no hint at all - "unknown" must never read like "zero".
 * Minimum volumes keep small pages from producing noise out of a handful of
 * impressions.
 */
final readonly class AnalyticsInsightService
{
    /**
     * Below this a click-through rate or an average position says little.
     */
    public const MINIMUM_IMPRESSIONS = 500;

    public const MANY_CLICKS = 100;

    public const FEW_PAGEVIEWS = 50;

    /**
     * Below this the SEO dimension shows red.
     */
    public const POOR_SEO_SCORE = 70;

    /**
     * Click-through rates that are clearly low for a position, not merely
     * below average. Real click curves sit well above these; flagging only the
     * clear cases keeps the hint meaningful. Beyond position 10 a low rate is
     * normal and says nothing.
     *
     * @var array<int, float> Highest position => lowest unremarkable rate
     */
    private const LOW_CTR_BY_POSITION = [
        3 => 0.05,
        6 => 0.02,
        10 => 0.01,
    ];

    private const STRIKING_DISTANCE_FROM = 5.0;
    private const STRIKING_DISTANCE_TO = 15.0;

    /**
     * @return list<Insight>
     */
    public function derive(PageMetrics $metrics, ?PageReport $report, bool $isKeyPage): array
    {
        $insights = [];
        $search = $metrics->get(SearchConsoleProvider::IDENTIFIER);
        $matomo = $metrics->get(MatomoProvider::IDENTIFIER);

        if ($search !== null && $search->status === ProviderStatus::Ok) {
            $impressions = (int)$search->value('impressions');
            $clicks = (int)$search->value('clicks');
            $ctr = (float)$search->value('ctr');
            $position = (float)$search->value('position');

            if ($impressions >= self::MINIMUM_IMPRESSIONS && $this->isClearlyLowCtr($ctr, $position)) {
                $insights[] = new Insight('lowClickThroughRate');
            }

            if ($impressions >= self::MINIMUM_IMPRESSIONS
                && $position >= self::STRIKING_DISTANCE_FROM
                && $position <= self::STRIKING_DISTANCE_TO
            ) {
                $insights[] = new Insight('strikingDistance');
            }

            if ($clicks >= self::MANY_CLICKS
                && $report !== null
                && $report->isDimensionReliable(Dimension::Seo)
                && $report->getScore(Dimension::Seo) < self::POOR_SEO_SCORE
            ) {
                $insights[] = new Insight('searchTrafficWithWeakSeo', [(string)$report->getScore(Dimension::Seo)]);
            }
        }

        // No data means nobody opened the page in the period - that counts as
        // few views. An error means the figure is unknown - that does not.
        if ($isKeyPage && $matomo !== null) {
            $fewViews = $matomo->status === ProviderStatus::NoData
                || ($matomo->status === ProviderStatus::Ok && (int)$matomo->value('pageviews') < self::FEW_PAGEVIEWS);

            if ($fewViews) {
                $insights[] = new Insight('keyPageFewViews');
            }
        }

        if ($metrics->canonicalPointsElsewhere) {
            $insights[] = new Insight('canonicalElsewhere');
        }

        return $insights;
    }

    private function isClearlyLowCtr(float $ctr, float $position): bool
    {
        if ($position <= 0.0) {
            return false;
        }

        foreach (self::LOW_CTR_BY_POSITION as $highestPosition => $threshold) {
            if ($position <= $highestPosition) {
                return $ctr < $threshold;
            }
        }

        return false;
    }
}
