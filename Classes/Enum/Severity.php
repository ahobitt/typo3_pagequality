<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Enum;

enum Severity: string
{
    case Ok = 'ok';
    case Notice = 'notice';
    case Problem = 'problem';

    /**
     * The check could not be evaluated, for example because the page contains
     * no element of the kind it inspects. Such results are excluded from the
     * score instead of being counted as a success.
     */
    case NotApplicable = 'notApplicable';

    /**
     * The check itself broke.
     *
     * Kept apart from NotApplicable because both leave the score, but they mean
     * opposite things: "there was nothing to measure" versus "we failed to
     * measure". Reporting a broken dimension as 100 would make a technical
     * defect look like a perfect result - the most dangerous failure mode a
     * quality dashboard can have.
     */
    case Error = 'error';

    /**
     * Share of the achievable points this severity is worth.
     */
    public function getScoreFactor(): float
    {
        return match ($this) {
            self::Ok => 1.0,
            self::Notice => 0.5,
            self::Problem => 0.0,
            self::NotApplicable, self::Error => 0.0,
        };
    }

    public function countsTowardsScore(): bool
    {
        return $this !== self::NotApplicable && $this !== self::Error;
    }

    /**
     * Position in the finding list. Defined on the enum so a new case cannot
     * be forgotten in a lookup table somewhere else - which is exactly how
     * Error once produced an undefined array key while sorting.
     */
    public function getSortOrder(): int
    {
        return match ($this) {
            self::Error => 0,
            self::Problem => 1,
            self::Notice => 2,
            self::Ok => 3,
            self::NotApplicable => 4,
        };
    }

    public function getSeverityClass(): string
    {
        return match ($this) {
            self::Ok => 'success',
            self::Notice => 'warning',
            self::Problem => 'danger',
            self::NotApplicable => 'notice',
            self::Error => 'error',
        };
    }
}
