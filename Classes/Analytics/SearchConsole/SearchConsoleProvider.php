<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analytics\SearchConsole;

use Ahobitt\PageQuality\Analytics\AnalyticsConfiguration;
use Ahobitt\PageQuality\Analytics\AnalyticsProviderInterface;
use Ahobitt\PageQuality\Analytics\Model\MetricsUrls;
use Ahobitt\PageQuality\Analytics\Model\Period;
use Ahobitt\PageQuality\Analytics\Model\ProviderResult;
use Ahobitt\PageQuality\Exception\AnalyticsRequestFailedException;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;

/**
 * Clicks, impressions, click-through rate and position from Search Console,
 * plus the top search queries per page.
 *
 * Page figures come from one query over the whole property, paginated. Only
 * the queries need one request per page, and only for pages that appeared in
 * search at all - most pages of a large site never do, and asking for them
 * would burn quota for empty answers.
 *
 * The query list is what the API returns: the top rows, not all of them.
 * Search Console omits rare queries for privacy, so the listed clicks usually
 * add up to less than the page total. Hence "top search queries".
 */
final class SearchConsoleProvider implements AnalyticsProviderInterface, LoggerAwareInterface
{
    use LoggerAwareTrait;

    public const IDENTIFIER = 'search-console';

    private const ROWS_PER_REQUEST = 25000;

    /**
     * Upper bound for the page query, as a safeguard against a runaway loop.
     */
    private const MAXIMUM_ROWS = 100000;

    public function __construct(
        private readonly SearchConsoleClient $client,
        private readonly SearchConsoleReportParser $parser,
        private readonly AnalyticsConfiguration $configuration,
    ) {}

    public function getIdentifier(): string
    {
        return self::IDENTIFIER;
    }

    public function isEnabled(): bool
    {
        return $this->configuration->isSearchConsoleEnabled();
    }

    /**
     * Search Console groups by canonical.
     */
    public function selectUrl(MetricsUrls $urls): string
    {
        return $urls->searchUrl;
    }

    public function fetch(array $urls, Period $period, bool $includeDetails = false): ProviderResult
    {
        if ($this->configuration->getSearchConsoleProperty() === '') {
            return ProviderResult::failure('Search Console is enabled, but analytics.searchConsole.property is not set.');
        }

        try {
            [$rows, $complete] = $this->fetchPageRows($period);
        } catch (AnalyticsRequestFailedException $exception) {
            return ProviderResult::failure($exception->getMessage());
        }

        $parsed = $this->parser->parsePages($rows, $urls);

        // With maxQueries = 0 no search term is ever requested, let alone stored.
        $queries = $includeDetails && $this->configuration->getSearchConsoleMaxQueries() > 0
            ? $this->fetchTopQueries($parsed, $period)
            : [];

        return ProviderResult::success($parsed['metrics'], $queries, $complete);
    }

    /**
     * @return array{0: list<array<string, mixed>>, 1: bool} Rows, and whether they are all rows
     * @throws AnalyticsRequestFailedException
     */
    private function fetchPageRows(Period $period): array
    {
        $rows = [];
        $startRow = 0;

        do {
            $batch = $this->client->query([
                'startDate' => $period->getStart(),
                'endDate' => $period->getEnd(),
                'dimensions' => ['page'],
                'rowLimit' => self::ROWS_PER_REQUEST,
                'startRow' => $startRow,
            ]);

            $rows = [...$rows, ...$batch];
            $startRow += self::ROWS_PER_REQUEST;
        } while (count($batch) === self::ROWS_PER_REQUEST && $startRow < self::MAXIMUM_ROWS);

        // Stopped at the safeguard with a full last batch: there may be more.
        $complete = count($batch) < self::ROWS_PER_REQUEST;

        return [$rows, $complete];
    }

    /**
     * A failure here costs only the query list of one page, never the page
     * figures. An exhausted quota stops the remaining lookups at once instead
     * of hammering the API.
     *
     * @param array{metrics: array<string, array{clicks: int, impressions: int, ctr: float, position: float}>, sourceUrls: array<string, string>} $parsed
     * @return array<string, list<array<string, mixed>>>
     */
    private function fetchTopQueries(array $parsed, Period $period): array
    {
        $limit = $this->configuration->getSearchConsoleMaxQueries();
        $queries = [];

        foreach ($parsed['metrics'] as $key => $metrics) {
            if ($metrics['impressions'] <= 0) {
                continue;
            }

            try {
                $rows = $this->client->query([
                    'startDate' => $period->getStart(),
                    'endDate' => $period->getEnd(),
                    'dimensions' => ['query'],
                    'dimensionFilterGroups' => [[
                        'filters' => [[
                            'dimension' => 'page',
                            'operator' => 'equals',
                            // Exactly as Search Console spells it - "equals"
                            // does not forgive a trailing slash.
                            'expression' => $parsed['sourceUrls'][$key],
                        ]],
                    ]],
                    'rowLimit' => $limit,
                ]);
            } catch (AnalyticsRequestFailedException $exception) {
                $this->logger?->notice('Top queries unavailable', ['page' => $key, 'reason' => $exception->getMessage()]);

                if ($exception->getCode() === SearchConsoleClient::QUOTA_EXCEEDED) {
                    break;
                }

                continue;
            }

            $queries[$key] = $this->parser->parseQueries($rows, $limit);
        }

        return $queries;
    }
}
