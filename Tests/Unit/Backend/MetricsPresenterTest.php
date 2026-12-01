<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Tests\Unit\Backend;

use Ahobitt\PageQuality\Analytics\AnalyticsInsightService;
use Ahobitt\PageQuality\Analytics\Model\DisplayFormat;
use Ahobitt\PageQuality\Analytics\Model\PageMetrics;
use Ahobitt\PageQuality\Analytics\Model\Period;
use Ahobitt\PageQuality\Analytics\Model\ProviderMetrics;
use Ahobitt\PageQuality\Analytics\TrendCalculator;
use Ahobitt\PageQuality\Backend\MetricsPresenter;
use Ahobitt\PageQuality\Enum\ProviderStatus;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * What an editor sees: with data, without, and after a provider failure.
 */
final class MetricsPresenterTest extends UnitTestCase
{
    private const NOW = 1790400000;

    #[Test]
    public function figuresAreFormattedForTheBackendLanguage(): void
    {
        $view = $this->present(['matomo' => $this->matomo()]);
        $pageviews = $view['providers'][0]['figures'][0];

        self::assertSame('12.430', $pageviews['value']);
        self::assertSame(['+12'], $pageviews['trend']['arguments']);
        self::assertSame('1:42 min', $view['providers'][0]['figures'][2]['value']);
    }

    #[Test]
    public function theEnglishBackendGetsEnglishSeparators(): void
    {
        $view = $this->present(['matomo' => $this->matomo()], new DisplayFormat('.', ',', 'Y-m-d'));

        self::assertSame('12,430', $view['providers'][0]['figures'][0]['value']);
    }

    /**
     * From 5.26 % to 5.56 % is 0.3 points - not "+6 %".
     */
    #[Test]
    public function theClickThroughRateChangesInPoints(): void
    {
        $ctr = $this->present(['search-console' => $this->search()])['providers'][0]['figures'][2];

        self::assertSame('5,6 %', $ctr['value']);
        self::assertSame(['+0,3'], $ctr['trend']['arguments']);
        self::assertStringEndsWith('trend.points', $ctr['trend']['key']);
    }

    /**
     * A smaller position is better: 9.1 to 8.3 reads as "0.8 places up".
     */
    #[Test]
    public function aFallingPositionReadsAsImprovement(): void
    {
        $position = $this->present(['search-console' => $this->search()])['providers'][0]['figures'][3];

        self::assertSame(['0,8'], $position['trend']['arguments']);
        self::assertSame('up', $position['trend']['direction']);
    }

    #[Test]
    public function withoutAStoredRowNothingIsAvailable(): void
    {
        $presenter = new MetricsPresenter(new TrendCalculator(), new AnalyticsInsightService());

        self::assertSame(['available' => false], $presenter->present(null, null, false, new DisplayFormat(), self::NOW));
    }

    /**
     * One failing source must not hide the other, and a failure is never
     * shown as zero.
     */
    #[Test]
    public function aFailedProviderShowsNoFiguresButTheOtherStays(): void
    {
        $view = $this->present(['matomo' => $this->matomo(), 'search-console' => ProviderMetrics::failed('Google API down')]);

        self::assertCount(3, $view['providers'][0]['figures']);
        self::assertSame('error', $view['providers'][1]['status']);
        self::assertSame([], $view['providers'][1]['figures']);
    }

    #[Test]
    public function aDisabledProviderIsNotShown(): void
    {
        $view = $this->present(['matomo' => $this->matomo(), 'search-console' => ProviderMetrics::disabled()]);

        self::assertSame(['matomo'], array_column($view['providers'], 'identifier'));
    }

    /**
     * "Previously unknown" must not read as "new".
     */
    #[Test]
    public function anUnknownPreviousPeriodShowsNoTrend(): void
    {
        $withoutPrevious = new ProviderMetrics(ProviderStatus::Ok, ['pageviews' => 100, 'entries' => 1, 'avgTime' => 1]);

        self::assertNull($this->present(['matomo' => $withoutPrevious])['providers'][0]['figures'][0]['trend']);
    }

    /**
     * Switched off today, gone today - not after the next metrics run.
     */
    #[Test]
    public function aProviderSwitchedOffSinceIsHidden(): void
    {
        $view = $this->present(['matomo' => $this->matomo(), 'search-console' => $this->search()], null, self::NOW - 3600, ['matomo']);

        self::assertSame(['matomo'], array_column($view['providers'], 'identifier'));
        self::assertFalse($view['hasSearchConsole']);
    }

    /**
     * A Matomo-only run must not make week-old Search Console figures look fresh.
     */
    #[Test]
    public function eachProviderKeepsItsOwnFreshness(): void
    {
        $oldSearch = new ProviderMetrics(ProviderStatus::Ok, ['clicks' => 1, 'impressions' => 1, 'ctr' => 1.0, 'position' => 1.0], [], false, '', [], self::NOW - 7 * 86400);
        $freshMatomo = new ProviderMetrics(ProviderStatus::Ok, ['pageviews' => 1, 'entries' => 1, 'avgTime' => 1], [], false, '', [], self::NOW - 3600);

        $view = $this->present(['matomo' => $freshMatomo, 'search-console' => $oldSearch]);

        self::assertFalse($view['providers'][0]['stale']);
        self::assertTrue($view['providers'][1]['stale']);
        self::assertTrue($view['stale']);
    }

    /**
     * The regression: Search Console switched off today, its stored figures
     * were hidden - but still produced Google hints.
     */
    #[Test]
    public function aSwitchedOffProviderProducesNoHints(): void
    {
        // Position 8.3 with 38,500 impressions would produce "striking distance".
        $view = $this->present(['matomo' => $this->matomo(), 'search-console' => $this->search()], null, self::NOW - 3600, ['matomo']);

        self::assertSame([], array_filter(
            array_column($view['insights'], 'key'),
            static fn(string $key): bool => str_ends_with($key, 'strikingDistance') || str_ends_with($key, 'lowClickThroughRate'),
        ));
    }

    #[Test]
    public function aSwitchedOnProviderStillProducesHints(): void
    {
        $view = $this->present(['matomo' => $this->matomo(), 'search-console' => $this->search()], null, self::NOW - 3600, ['matomo', 'search-console']);

        self::assertContains('LLL:EXT:ue_pagequality/Resources/Private/Language/locallang.xlf:insight.strikingDistance', array_column($view['insights'], 'key'));
    }

    #[Test]
    public function oldFiguresAreMarked(): void
    {
        self::assertTrue($this->present(['matomo' => $this->matomo()], null, self::NOW - 4 * 86400)['stale']);
    }

    /**
     * @param array<string, ProviderMetrics> $providers
     * @param list<string>|null $enabled
     * @return array<string, mixed>
     */
    private function present(array $providers, ?DisplayFormat $format = null, int $fetchedAt = self::NOW - 3600, ?array $enabled = null): array
    {
        $metrics = new PageMetrics(
            20,
            1,
            'https://www.uni-erfurt.de/studium/lehramt',
            new Period(new \DateTimeImmutable('2026-08-27'), new \DateTimeImmutable('2026-09-23')),
            $providers,
            $fetchedAt,
        );

        return (new MetricsPresenter(new TrendCalculator(), new AnalyticsInsightService()))
            ->present($metrics, null, false, $format ?? new DisplayFormat(',', '.', 'd.m.Y'), self::NOW, $enabled);
    }

    private function matomo(): ProviderMetrics
    {
        return new ProviderMetrics(
            ProviderStatus::Ok,
            ['pageviews' => 12430, 'entries' => 4120, 'avgTime' => 102],
            ['pageviews' => 11098, 'entries' => 4120, 'avgTime' => 90],
            true,
        );
    }

    private function search(): ProviderMetrics
    {
        return new ProviderMetrics(
            ProviderStatus::Ok,
            ['clicks' => 2140, 'impressions' => 38500, 'ctr' => 0.0556, 'position' => 8.3],
            ['clicks' => 2000, 'impressions' => 36000, 'ctr' => 0.0526, 'position' => 9.1],
            true,
        );
    }
}
