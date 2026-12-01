<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analysis;

use Ahobitt\PageQuality\Enum\Dimension;
use Ahobitt\PageQuality\Model\CheckResult;

/**
 * Turns individual findings into one score per dimension.
 *
 * Results marked as not applicable are excluded rather than counted as passed,
 * so a page without images is not rewarded for having no missing alt texts.
 */
final readonly class ScoreCalculator
{
    /**
     * @param list<CheckResult> $results
     * @return array<string, int> Keyed by Dimension::value, values 0-100
     */
    public function calculate(array $results): array
    {
        $scores = [];

        foreach (Dimension::cases() as $dimension) {
            $achieved = 0.0;
            $achievable = 0.0;

            foreach ($results as $result) {
                if ($result->dimension !== $dimension || !$result->severity->countsTowardsScore()) {
                    continue;
                }

                $achievable += $result->weight;
                $achieved += $result->weight * $result->severity->getScoreFactor();
            }

            $scores[$dimension->value] = $achievable > 0.0
                ? (int)round($achieved / $achievable * 100)
                : 100;
        }

        return $scores;
    }
}
