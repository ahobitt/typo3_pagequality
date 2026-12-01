<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analytics\Model;

final readonly class MetricsUpdateSummary
{
    /**
     * @param array<string, array<string, int>> $statusCounts provider => status => count
     * @param list<string> $unresolved
     * @param list<string> $errors provider: message, once per distinct message
     */
    public function __construct(
        public ?Period $period,
        public int $saved,
        public int $skipped,
        public array $statusCounts,
        public array $unresolved,
        public array $errors,
    ) {}

    /**
     * True when every active provider failed for every page it was asked
     * about - an outage or a configuration problem, not a data gap.
     *
     * Switched off providers are left out of the judgement entirely. An
     * earlier version let a disabled provider end the check early with
     * "false", so a job whose only active provider had failed completely
     * still reported success to the scheduler.
     */
    public function hasOnlyFailures(): bool
    {
        $activeSeen = false;

        foreach ($this->statusCounts as $counts) {
            $relevant = array_diff_key($counts, ['disabled' => true]);
            if ($relevant === []) {
                continue;
            }

            $activeSeen = true;
            if (array_keys($relevant) !== ['error']) {
                return false;
            }
        }

        return $activeSeen;
    }
}
