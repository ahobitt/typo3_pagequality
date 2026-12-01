<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analytics\SearchConsole;

use Ahobitt\PageQuality\Analytics\UrlNormalizer;

/**
 * Turns Search Analytics rows into metrics per requested page.
 *
 * Free of HTTP and credentials, so the rules can be tested directly.
 *
 * Several Search Console URLs can describe one page - with and without a
 * trailing slash, over http and https. They are combined correctly: clicks and
 * impressions add up, the click-through rate is recomputed from the sums
 * (averaging rates would be wrong), and the position is averaged weighted by
 * impressions, the way Search Console itself averages it.
 */
final readonly class SearchConsoleReportParser
{
    public function __construct(private UrlNormalizer $normalizer) {}

    /**
     * @param list<array<string, mixed>> $rows Rows of a query by "page"
     * @param list<string> $urls The pages asked about
     * @return array{metrics: array<string, array{clicks: int, impressions: int, ctr: float, position: float}>, sourceUrls: array<string, string>}
     *         sourceUrls: per page the address as Search Console spells it,
     *         needed for the exact-match filter of the query lookup
     */
    public function parsePages(array $rows, array $urls): array
    {
        $totals = [];

        foreach ($rows as $row) {
            $sourceUrl = is_string($row['keys'][0] ?? null) ? $row['keys'][0] : '';
            if ($sourceUrl === '') {
                continue;
            }

            $key = $this->normalizer->normalize($sourceUrl);
            $impressions = $this->number($row['impressions'] ?? 0);

            $totals[$key] ??= ['clicks' => 0, 'impressions' => 0, 'positionWeight' => 0.0, 'source' => $sourceUrl, 'sourceImpressions' => -1];
            $totals[$key]['clicks'] += $this->number($row['clicks'] ?? 0);
            $totals[$key]['impressions'] += $impressions;
            $totals[$key]['positionWeight'] += $this->float($row['position'] ?? 0) * $impressions;

            if ($impressions > $totals[$key]['sourceImpressions']) {
                $totals[$key]['source'] = $sourceUrl;
                $totals[$key]['sourceImpressions'] = $impressions;
            }
        }

        $metrics = [];
        $sourceUrls = [];

        foreach ($urls as $url) {
            $key = $this->normalizer->normalize($url);
            $total = $totals[$key] ?? null;
            if ($total === null) {
                continue;
            }

            $impressions = $total['impressions'];
            $metrics[$key] = [
                'clicks' => $total['clicks'],
                'impressions' => $impressions,
                'ctr' => $impressions > 0 ? round($total['clicks'] / $impressions, 6) : 0.0,
                'position' => $impressions > 0 ? round($total['positionWeight'] / $impressions, 4) : 0.0,
            ];
            $sourceUrls[$key] = $total['source'];
        }

        return ['metrics' => $metrics, 'sourceUrls' => $sourceUrls];
    }

    /**
     * @param list<array<string, mixed>> $rows Rows of a query by "query"
     * @return list<array{query: string, clicks: int, impressions: int, ctr: float, position: float}>
     */
    public function parseQueries(array $rows, int $limit): array
    {
        $queries = [];

        foreach ($rows as $row) {
            $query = is_string($row['keys'][0] ?? null) ? trim($row['keys'][0]) : '';
            if ($query === '') {
                continue;
            }

            $queries[] = [
                'query' => $query,
                'clicks' => $this->number($row['clicks'] ?? 0),
                'impressions' => $this->number($row['impressions'] ?? 0),
                'ctr' => round($this->float($row['ctr'] ?? 0), 6),
                'position' => round($this->float($row['position'] ?? 0), 2),
            ];
        }

        usort($queries, static fn(array $a, array $b): int => $b['clicks'] <=> $a['clicks'] ?: $b['impressions'] <=> $a['impressions']);

        return array_slice($queries, 0, max(0, $limit));
    }

    private function number(mixed $value): int
    {
        return is_numeric($value) ? (int)round((float)$value) : 0;
    }

    private function float(mixed $value): float
    {
        return is_numeric($value) ? (float)$value : 0.0;
    }
}
