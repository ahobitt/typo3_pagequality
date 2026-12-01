<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Model;

/**
 * The dates a human reader can find on the page.
 *
 * Dates written without a year ("zum 15.10.") are kept separately, because a
 * structured claim of 2026-10-15 is considered covered by them: demanding a
 * year that editors legitimately omit would produce noise, not insight.
 */
final readonly class DateMentions
{
    /**
     * @param list<string> $fullDates Normalised as Y-m-d
     * @param list<string> $dayMonthDates Normalised as m-d
     */
    public function __construct(
        public array $fullDates,
        public array $dayMonthDates,
    ) {}

    public function isEmpty(): bool
    {
        return $this->fullDates === [] && $this->dayMonthDates === [];
    }

    /**
     * @param string $isoDate Y-m-d
     */
    public function contains(string $isoDate): bool
    {
        if (in_array($isoDate, $this->fullDates, true)) {
            return true;
        }

        return in_array(substr($isoDate, 5), $this->dayMonthDates, true);
    }

    /**
     * @return list<string> Human readable, for the finding message
     */
    public function format(int $limit = 5): array
    {
        $formatted = [];

        foreach ($this->fullDates as $date) {
            $formatted[] = implode('.', array_reverse(explode('-', $date)));
        }

        foreach ($this->dayMonthDates as $dayMonth) {
            [$month, $day] = explode('-', $dayMonth);
            $formatted[] = $day . '.' . $month . '.';
        }

        return array_slice(array_values(array_unique($formatted)), 0, $limit);
    }
}
