<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analysis;

use Ahobitt\PageQuality\Model\DateMentions;

/**
 * Finds dates in German prose.
 *
 * Deliberately generous: this set is only ever used to confirm a structured
 * claim, never to raise one. A spurious match therefore suppresses a finding
 * instead of inventing one, which is the direction an editorial tool should
 * fail in.
 */
final readonly class GermanDateExtractor
{
    /**
     * @var array<string, int>
     */
    private const MONTH_NAMES = [
        'januar' => 1, 'jan' => 1, 'jänner' => 1,
        'februar' => 2, 'feb' => 2,
        'märz' => 3, 'maerz' => 3, 'mrz' => 3, 'mär' => 3,
        'april' => 4, 'apr' => 4,
        'mai' => 5,
        'juni' => 6, 'jun' => 6,
        'juli' => 7, 'jul' => 7,
        'august' => 8, 'aug' => 8,
        'september' => 9, 'sept' => 9, 'sep' => 9,
        'oktober' => 10, 'okt' => 10,
        'november' => 11, 'nov' => 11,
        'dezember' => 12, 'dez' => 12,
    ];

    /**
     * Whether this extractor understands dates as written in the given
     * language. "21. Oktober 2026" is covered, "October 21, 2026" is not - and
     * guessing at it would turn a correct English page into a false finding.
     */
    public function supportsLanguage(string $languageTag): bool
    {
        $primary = strtolower(explode('-', trim($languageTag))[0]);

        return $primary === '' || $primary === 'de';
    }

    public function extract(string $text): DateMentions
    {
        $fullDates = [];
        $dayMonthDates = [];
        $remaining = $text;

        // Each pattern consumes its matches so that a later, looser pattern
        // cannot re-read part of an already recognised date.
        $remaining = $this->consume(
            '/\b(\d{4})-(\d{1,2})-(\d{1,2})\b/',
            $remaining,
            function (array $match) use (&$fullDates): bool {
                return $this->addFullDate($fullDates, (int)$match[3], (int)$match[2], (int)$match[1]);
            },
        );

        $remaining = $this->consume(
            '/\b(\d{1,2})\.\s?(\d{1,2})\.\s?(\d{4})\b/',
            $remaining,
            function (array $match) use (&$fullDates): bool {
                return $this->addFullDate($fullDates, (int)$match[1], (int)$match[2], (int)$match[3]);
            },
        );

        $remaining = $this->consume(
            '/\b(\d{1,2})\.\s*([A-Za-zÄÖÜäöüß]+)\.?\s+(\d{4})\b/u',
            $remaining,
            function (array $match) use (&$fullDates): bool {
                $month = $this->resolveMonth($match[2]);

                return $month !== null && $this->addFullDate($fullDates, (int)$match[1], $month, (int)$match[3]);
            },
        );

        $remaining = $this->consume(
            '/\b(\d{1,2})\.\s*([A-Za-zÄÖÜäöüß]+)\.?/u',
            $remaining,
            function (array $match) use (&$dayMonthDates): bool {
                $month = $this->resolveMonth($match[2]);

                return $month !== null && $this->addDayMonth($dayMonthDates, (int)$match[1], $month);
            },
        );

        $this->consume(
            '/\b(\d{1,2})\.\s?(\d{1,2})\.(?!\d)/',
            $remaining,
            function (array $match) use (&$dayMonthDates): bool {
                return $this->addDayMonth($dayMonthDates, (int)$match[1], (int)$match[2]);
            },
        );

        return new DateMentions(array_values(array_unique($fullDates)), array_values(array_unique($dayMonthDates)));
    }

    /**
     * Replaces every recognised date with a blank so that a later, looser
     * pattern cannot re-read part of it. A match the collector rejects - "1. "
     * followed by a word that is not a month - is left untouched, otherwise a
     * failed guess would swallow a date that a later pattern still recognises.
     *
     * @param callable(array<int, string>): bool $collector
     */
    private function consume(string $pattern, string $subject, callable $collector): string
    {
        return (string)preg_replace_callback(
            $pattern,
            static function (array $match) use ($collector): string {
                /** @var array<int, string> $match */
                return $collector($match) ? ' ' : $match[0];
            },
            $subject,
        );
    }

    private function resolveMonth(string $name): ?int
    {
        return self::MONTH_NAMES[mb_strtolower(rtrim($name, '.'))] ?? null;
    }

    /**
     * @param list<string> $dates
     */
    private function addFullDate(array &$dates, int $day, int $month, int $year): bool
    {
        if (!$this->isValid($day, $month)) {
            return false;
        }

        $dates[] = sprintf('%04d-%02d-%02d', $year, $month, $day);

        return true;
    }

    /**
     * @param list<string> $dates
     */
    private function addDayMonth(array &$dates, int $day, int $month): bool
    {
        if (!$this->isValid($day, $month)) {
            return false;
        }

        $dates[] = sprintf('%02d-%02d', $month, $day);

        return true;
    }

    private function isValid(int $day, int $month): bool
    {
        return $day >= 1 && $day <= 31 && $month >= 1 && $month <= 12;
    }
}
