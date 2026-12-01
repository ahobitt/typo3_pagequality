<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Tests\Unit\Analytics\Matomo;

use Ahobitt\PageQuality\Analytics\Matomo\MatomoReportParser;
use Ahobitt\PageQuality\Analytics\UrlNormalizer;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class MatomoReportParserTest extends UnitTestCase
{
    private const PAGE = 'https://www.uni-erfurt.de/studium/lehramt';

    /**
     * Several rows describe one page - with and without trailing slash, with
     * tracking parameters. They are added up, the time weighted by views.
     * Numbers arrive as strings in some Matomo versions.
     */
    #[Test]
    public function variantsOfOnePageAreAddedUp(): void
    {
        $metrics = $this->parse([
            ['url' => self::PAGE, 'nb_hits' => '900', 'entry_nb_visits' => '300', 'avg_time_on_page' => '100'],
            ['url' => self::PAGE . '/', 'nb_hits' => 90, 'entry_nb_visits' => 30, 'avg_time_on_page' => 50],
            ['url' => self::PAGE . '?utm_source=x', 'nb_hits' => 10, 'entry_nb_visits' => 5, 'avg_time_on_page' => 10],
        ], [self::PAGE]);

        self::assertSame(['pageviews' => 1000, 'entries' => 335, 'avgTime' => 95], $metrics['www.uni-erfurt.de/studium/lehramt']);
    }

    #[Test]
    public function aRowWithOnlyAPathLabelIsFound(): void
    {
        $metrics = $this->parse([['label' => '/kontakt', 'nb_hits' => 40, 'entry_nb_visits' => 4, 'avg_time_on_page' => 30]], ['https://www.uni-erfurt.de/kontakt']);

        self::assertSame(40, $metrics['www.uni-erfurt.de/kontakt']['pageviews']);
    }

    /**
     * A page nobody opened is absent, which the collector turns into
     * "no data" - never into a fabricated zero.
     */
    #[Test]
    public function aPageWithoutViewsIsAbsent(): void
    {
        self::assertSame([], $this->parse([], [self::PAGE]));
    }

    /**
     * Visitor based figures depend on recognising people, which cookie-free
     * Matomo can only guess. They are not taken over.
     */
    #[Test]
    public function visitorBasedFiguresAreNotTakenOver(): void
    {
        $metrics = $this->parse([['url' => self::PAGE, 'nb_hits' => 10, 'nb_visits' => 8, 'nb_uniq_visitors' => 7]], [self::PAGE]);

        self::assertSame(['pageviews', 'entries', 'avgTime'], array_keys($metrics['www.uni-erfurt.de/studium/lehramt']));
    }

    /**
     * The regression: the path index held every row, so a page on the main
     * host received the views of the same path on another host of the same
     * Matomo site.
     */
    #[Test]
    public function aRowOfAnotherHostIsNotMatchedByPath(): void
    {
        self::assertSame([], $this->parse(
            [['url' => 'https://blog.uni-erfurt.de/kontakt', 'nb_hits' => 500, 'entry_nb_visits' => 50, 'avg_time_on_page' => 30]],
            ['https://www.uni-erfurt.de/kontakt'],
        ));
    }

    /**
     * The raw sum is divided once instead of re-weighting rounded averages.
     */
    #[Test]
    public function theRawTimeSumIsPreferredOverTheAverage(): void
    {
        $metrics = $this->parse(
            [['url' => self::PAGE, 'nb_hits' => 2, 'entry_nb_visits' => 1, 'avg_time_on_page' => 999, 'sum_time_spent' => 60]],
            [self::PAGE],
        );

        self::assertSame(30, $metrics['www.uni-erfurt.de/studium/lehramt']['avgTime']);
    }

    /**
     * @param array<mixed> $rows
     * @param list<string> $urls
     * @return array<string, array<string, int|float>>
     */
    private function parse(array $rows, array $urls): array
    {
        return (new MatomoReportParser(new UrlNormalizer()))->parse($rows, $urls);
    }
}
