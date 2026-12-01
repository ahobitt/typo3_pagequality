<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analytics\Matomo;

use Ahobitt\PageQuality\Analytics\UrlNormalizer;

/**
 * Turns a flat Matomo page report into metrics per requested page.
 *
 * Free of HTTP and configuration, so the matching rules - the part most likely
 * to go wrong with real data - can be tested directly.
 */
final readonly class MatomoReportParser
{
    public function __construct(private UrlNormalizer $normalizer) {}

    /**
     * @param array<mixed> $rows Rows of Actions.getPageUrls with flat=1
     * @param list<string> $urls The pages asked about
     * @return array<string, array<string, int|float>> Keyed by normalised URL
     */
    public function parse(array $rows, array $urls): array
    {
        return $this->match($urls, $this->index($rows));
    }

    /**
     * Aggregates the report rows by page. Several rows can describe one page -
     * tracked with and without a trailing slash, or with tracking parameters -
     * and are added up; the time on page is weighted by page views.
     *
     * @param array<mixed> $rows
     * @return array{byUrl: array<string, array{pageviews: int, entries: int, timeSpent: float}>, byPath: array<string, array{pageviews: int, entries: int, timeSpent: float}>}
     */
    private function index(array $rows): array
    {
        $byUrl = [];
        $byPath = [];

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $pageviews = $this->number($row['nb_hits'] ?? 0);
            if ($pageviews <= 0) {
                continue;
            }

            $entries = $this->number($row['entry_nb_visits'] ?? 0);

            // Matomo defines the average as sum_time_spent / nb_hits. Summing
            // the raw value and dividing once avoids compounding the rounding
            // of every variant's average; the average is the fallback.
            $timeSpent = is_numeric($row['sum_time_spent'] ?? null)
                ? (float)$row['sum_time_spent']
                : $this->number($row['avg_time_on_page'] ?? 0) * $pageviews;

            $url = is_string($row['url'] ?? null) ? $row['url'] : '';
            $label = is_string($row['label'] ?? null) ? $row['label'] : '';

            if ($url !== '') {
                // A row that names its host is matched by host and path only.
                // Letting it into the path index as well gave
                // www.example.org/kontakt the views of blog.example.org/kontakt
                // whenever one Matomo site covers several hosts.
                $this->add($byUrl, $this->normalizer->normalize($url), $pageviews, $entries, $timeSpent);

                continue;
            }

            // Some Matomo versions report flat rows with a path label only.
            // Those can only be matched by path; on a site covering several
            // hosts that stays ambiguous, which the README notes.
            $this->add($byPath, $this->normalizer->normalizePath($label), $pageviews, $entries, $timeSpent);
        }

        return ['byUrl' => $byUrl, 'byPath' => $byPath];
    }

    /**
     * @param list<string> $urls
     * @param array{byUrl: array<string, array{pageviews: int, entries: int, timeSpent: float}>, byPath: array<string, array{pageviews: int, entries: int, timeSpent: float}>} $index
     * @return array<string, array<string, int|float>>
     */
    private function match(array $urls, array $index): array
    {
        $matched = [];

        foreach ($urls as $url) {
            $key = $this->normalizer->normalize($url);
            $totals = $index['byUrl'][$key] ?? $index['byPath'][$this->normalizer->normalizePath($url)] ?? null;

            if ($totals === null) {
                continue;
            }

            $matched[$key] = [
                'pageviews' => $totals['pageviews'],
                'entries' => $totals['entries'],
                'avgTime' => (int)round($totals['timeSpent'] / $totals['pageviews']),
            ];
        }

        return $matched;
    }

    /**
     * @param array<string, array{pageviews: int, entries: int, timeSpent: float}> $index
     */
    private function add(array &$index, string $key, int $pageviews, int $entries, float $timeSpent): void
    {
        $index[$key] ??= ['pageviews' => 0, 'entries' => 0, 'timeSpent' => 0.0];
        $index[$key]['pageviews'] += $pageviews;
        $index[$key]['entries'] += $entries;
        $index[$key]['timeSpent'] += $timeSpent;
    }

    /**
     * Matomo returns numbers as integers or as numeric strings, depending on
     * the metric and the version.
     */
    private function number(mixed $value): int
    {
        return is_numeric($value) ? (int)round((float)$value) : 0;
    }
}
