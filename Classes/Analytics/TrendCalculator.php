<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analytics;

/**
 * Change against the previous period, with the right unit per figure.
 *
 * Counts change in percent. A rate such as the click-through rate changes in
 * percentage points - "+50 %" for 2 % to 3 % would be technically true and
 * badly misleading. Position runs the other way round: a smaller number is
 * better, so the sign is flipped to make "+" always mean "improved".
 */
final readonly class TrendCalculator
{
    /**
     * @return float|null Percent; null when there is nothing to compare
     *                    against (previously zero, now more): "new"
     */
    public function percentChange(float $current, float $previous): ?float
    {
        if ($previous <= 0.0) {
            return $current > 0.0 ? null : 0.0;
        }

        return ($current - $previous) / $previous * 100;
    }

    /**
     * @param float $current Ratio, e.g. 0.056 for 5.6 %
     * @param float $previous Ratio
     * @return float Percentage points
     */
    public function pointChange(float $current, float $previous): float
    {
        return ($current - $previous) * 100;
    }

    /**
     * @return float|null Positive means the page moved up; null when either
     *                    period had no position at all
     */
    public function positionChange(float $current, float $previous): ?float
    {
        if ($current <= 0.0 || $previous <= 0.0) {
            return null;
        }

        return $previous - $current;
    }
}
