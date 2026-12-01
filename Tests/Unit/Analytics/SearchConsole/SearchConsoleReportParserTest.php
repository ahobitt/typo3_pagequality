<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Tests\Unit\Analytics\SearchConsole;

use Ahobitt\PageQuality\Analytics\SearchConsole\SearchConsoleReportParser;
use Ahobitt\PageQuality\Analytics\UrlNormalizer;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class SearchConsoleReportParserTest extends UnitTestCase
{
    private const PAGE = 'https://www.uni-erfurt.de/studium/lehramt';
    private const KEY = 'www.uni-erfurt.de/studium/lehramt';

    /**
     * Rates are recomputed from the sums - averaging two rates would be wrong -
     * and the position is weighted by impressions, as Search Console does.
     */
    #[Test]
    public function variantsOfOnePageAreCombinedCorrectly(): void
    {
        $parsed = $this->parser()->parsePages([
            ['keys' => [self::PAGE . '/'], 'clicks' => 200, 'impressions' => 3000, 'ctr' => 0.0667, 'position' => 6.0],
            ['keys' => [self::PAGE], 'clicks' => 20, 'impressions' => 1000, 'ctr' => 0.02, 'position' => 10.0],
        ], [self::PAGE]);

        self::assertSame(['clicks' => 220, 'impressions' => 4000, 'ctr' => 0.055, 'position' => 7.0], $parsed['metrics'][self::KEY]);
    }

    /**
     * The query lookup filters with "equals", which does not forgive a
     * trailing slash - so the spelling Search Console uses is kept.
     */
    #[Test]
    public function theSpellingWithMostImpressionsIsKeptForTheFilter(): void
    {
        $parsed = $this->parser()->parsePages([
            ['keys' => [self::PAGE . '/'], 'clicks' => 1, 'impressions' => 3000, 'position' => 6.0],
            ['keys' => [self::PAGE], 'clicks' => 1, 'impressions' => 10, 'position' => 6.0],
        ], [self::PAGE]);

        self::assertSame(self::PAGE . '/', $parsed['sourceUrls'][self::KEY]);
    }

    #[Test]
    public function aPageNeverShownInSearchIsAbsent(): void
    {
        self::assertSame([], $this->parser()->parsePages([], [self::PAGE])['metrics']);
    }

    #[Test]
    public function queriesAreSortedByClicksAndLimited(): void
    {
        $queries = $this->parser()->parseQueries([
            ['keys' => ['lehramt erfurt'], 'clicks' => 50, 'impressions' => 900],
            ['keys' => ['lehramt studieren'], 'clicks' => 120, 'impressions' => 2000],
            ['keys' => ['uni erfurt lehramt nc'], 'clicks' => 50, 'impressions' => 1500],
            ['keys' => ['grundschullehramt'], 'clicks' => 10, 'impressions' => 300],
        ], 3);

        self::assertSame(['lehramt studieren', 'uni erfurt lehramt nc', 'lehramt erfurt'], array_column($queries, 'query'));
    }

    private function parser(): SearchConsoleReportParser
    {
        return new SearchConsoleReportParser(new UrlNormalizer());
    }
}
