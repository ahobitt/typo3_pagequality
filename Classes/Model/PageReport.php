<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Model;

use Ahobitt\PageQuality\Enum\Dimension;
use Ahobitt\PageQuality\Enum\Severity;

final readonly class PageReport
{
    /**
     * @param list<CheckResult> $results
     * @param array<string, int> $scores Keyed by Dimension::value, values 0-100
     */
    public function __construct(
        public int $pageUid,
        public int $languageId,
        public int $pageTimestamp,
        public array $results,
        public array $scores,
        public bool $renderedFromPreview = false,
        public ?SearchSnippet $snippet = null,
        /**
         * The address the page was fetched from, and the canonical it declares.
         * Stored so the metrics update can look the page up in the analytics
         * services without rendering it again.
         */
        public string $resolvedUrl = '',
        public string $canonicalUrl = '',
        /**
         * How long the analysis took, split into fetching the page and
         * running the checks.
         *
         * @var array{requests?: list<array{kind: string, status: int, ms: int}>, fetchMs?: int, checksMs?: int, totalMs?: int}
         */
        public array $timings = [],
    ) {}

    /**
     * Rebuilds a report from its stored row, so an editor returning to a page
     * sees the findings again instead of only being told they are old.
     *
     * @param array<string, mixed> $record
     */
    public static function fromStoredRecord(array $record): self
    {
        $decoded = json_decode(is_string($record['results'] ?? null) ? $record['results'] : '[]', true);

        $results = [];
        foreach (is_array($decoded) ? $decoded : [] as $entry) {
            $result = is_array($entry) ? CheckResult::fromArray($entry) : null;
            if ($result !== null) {
                $results[] = $result;
            }
        }

        return new self(
            pageUid: (int)($record['page_uid'] ?? 0),
            languageId: (int)($record['sys_language_uid'] ?? 0),
            pageTimestamp: (int)($record['page_tstamp'] ?? 0),
            results: $results,
            scores: [
                Dimension::Seo->value => (int)($record['score_seo'] ?? 0),
                Dimension::Geo->value => (int)($record['score_geo'] ?? 0),
                Dimension::Accessibility->value => (int)($record['score_accessibility'] ?? 0),
            ],
            renderedFromPreview: (bool)($record['rendered_from_preview'] ?? false),
            snippet: self::snippetFromStoredValue($record['snippet'] ?? null),
            resolvedUrl: is_string($record['resolved_url'] ?? null) ? $record['resolved_url'] : '',
            canonicalUrl: is_string($record['canonical_url'] ?? null) ? $record['canonical_url'] : '',
            timings: self::timingsFromStoredValue($record['timings'] ?? null),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function timingsFromStoredValue(mixed $value): array
    {
        $decoded = is_string($value) && $value !== '' ? json_decode($value, true) : null;

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Reports stored before the preview existed have no snippet; they simply
     * show none until the page is analysed again.
     */
    private static function snippetFromStoredValue(mixed $value): ?SearchSnippet
    {
        if (!is_string($value) || $value === '') {
            return null;
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? SearchSnippet::fromArray($decoded) : null;
    }

    /**
     * @return list<CheckResult>
     */
    public function getResultsForDimension(Dimension $dimension): array
    {
        return array_values(array_filter(
            $this->results,
            static fn(CheckResult $result): bool => $result->dimension === $dimension,
        ));
    }

    public function getScore(Dimension $dimension): int
    {
        return $this->scores[$dimension->value] ?? 0;
    }

    /**
     * False when at least one check in this dimension failed technically, so
     * the score is computed from an incomplete set and must not be presented
     * as a verdict.
     */
    public function isDimensionReliable(Dimension $dimension): bool
    {
        foreach ($this->results as $result) {
            if ($result->dimension === $dimension && $result->severity === Severity::Error) {
                return false;
            }
        }

        return true;
    }

    public function countBySeverity(Severity $severity): int
    {
        return count(array_filter(
            $this->results,
            static fn(CheckResult $result): bool => $result->severity === $severity,
        ));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function toArray(): array
    {
        return array_map(
            static fn(CheckResult $result): array => $result->toArray(),
            $this->results,
        );
    }
}
