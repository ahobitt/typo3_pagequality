<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Tests\Unit\Analytics;

use Ahobitt\PageQuality\Analytics\AnalyticsInsightService;
use Ahobitt\PageQuality\Analytics\Model\PageMetrics;
use Ahobitt\PageQuality\Analytics\Model\Period;
use Ahobitt\PageQuality\Analytics\Model\ProviderMetrics;
use Ahobitt\PageQuality\Enum\Dimension;
use Ahobitt\PageQuality\Enum\ProviderStatus;
use Ahobitt\PageQuality\Enum\Severity;
use Ahobitt\PageQuality\Model\CheckResult;
use Ahobitt\PageQuality\Model\PageReport;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class AnalyticsInsightServiceTest extends UnitTestCase
{
    #[Test]
    public function aLowRateOnATopPositionIsPointedOut(): void
    {
        self::assertSame(['lowClickThroughRate'], $this->hints(['search-console' => $this->search(5000, 75, 0.015, 2.0)]));
    }

    /**
     * 1.5 % is unremarkable on position 8. The rule knows that.
     */
    #[Test]
    public function aLowRateIsJudgedByPosition(): void
    {
        self::assertNotContains('lowClickThroughRate', $this->hints(['search-console' => $this->search(5000, 75, 0.015, 8.0)]));
    }

    #[Test]
    public function smallVolumesProduceNoNoise(): void
    {
        self::assertSame([], $this->hints(['search-console' => $this->search(100, 1, 0.01, 2.0)]));
    }

    #[Test]
    public function positionsFiveToFifteenAreStrikingDistance(): void
    {
        self::assertContains('strikingDistance', $this->hints(['search-console' => $this->search(38500, 2140, 0.0556, 8.3)]));
    }

    #[Test]
    public function muchSearchTrafficRaisesThePriorityOfAWeakSeoScore(): void
    {
        self::assertContains(
            'searchTrafficWithWeakSeo',
            $this->hints(['search-console' => $this->search(38500, 2140, 0.0556, 8.3)], $this->report(35)),
        );
        self::assertNotContains(
            'searchTrafficWithWeakSeo',
            $this->hints(['search-console' => $this->search(38500, 2140, 0.0556, 8.3)], $this->report(90)),
        );
    }

    #[Test]
    public function aRarelyVisitedKeyPageIsPointedOut(): void
    {
        self::assertSame(['keyPageFewViews'], $this->hints(['matomo' => new ProviderMetrics(ProviderStatus::Ok, ['pageviews' => 20])], null, true));
        self::assertSame(['keyPageFewViews'], $this->hints(['matomo' => new ProviderMetrics(ProviderStatus::NoData)], null, true));
    }

    /**
     * Unknown is not zero: a failed provider yields no hint at all.
     */
    #[Test]
    public function aFailedProviderProducesNoHints(): void
    {
        self::assertSame([], $this->hints(['matomo' => ProviderMetrics::failed('down')], null, true));
        self::assertSame([], $this->hints(['search-console' => ProviderMetrics::failed('down')], $this->report(35)));
    }

    /**
     * @param array<string, ProviderMetrics> $providers
     * @return list<string>
     */
    private function hints(array $providers, ?PageReport $report = null, bool $isKeyPage = false): array
    {
        $metrics = new PageMetrics(
            20,
            1,
            'https://www.uni-erfurt.de/',
            new Period(new \DateTimeImmutable('2026-08-27'), new \DateTimeImmutable('2026-09-23')),
            $providers,
            1790380000,
        );

        return array_map(
            static fn($insight): string => $insight->identifier,
            (new AnalyticsInsightService())->derive($metrics, $report, $isKeyPage),
        );
    }

    private function search(int $impressions, int $clicks, float $ctr, float $position): ProviderMetrics
    {
        return new ProviderMetrics(ProviderStatus::Ok, ['clicks' => $clicks, 'impressions' => $impressions, 'ctr' => $ctr, 'position' => $position]);
    }

    private function report(int $seoScore): PageReport
    {
        return new PageReport(
            20,
            1,
            0,
            [CheckResult::create('seo.x', Dimension::Seo, $seoScore >= 70 ? Severity::Ok : Severity::Problem, 'k', weight: 1)],
            ['seo' => $seoScore, 'geo' => 80, 'accessibility' => 90],
        );
    }
}
