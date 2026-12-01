<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analytics;

use Ahobitt\PageQuality\Analytics\Model\Period;

final readonly class PeriodCalculator
{
    public function __construct(private AnalyticsConfiguration $configuration) {}

    /**
     * The current reporting period: whole days, ending "lag" days before today.
     *
     * @param \DateTimeImmutable|null $today Injected in tests; the real date otherwise
     */
    public function current(?\DateTimeImmutable $today = null): Period
    {
        return self::calculate(
            $today ?? new \DateTimeImmutable('today'),
            $this->configuration->getPeriodDays(),
            $this->configuration->getLagDays(),
        );
    }

    /**
     * The rule itself, free of configuration so it can be tested directly.
     */
    public static function calculate(\DateTimeImmutable $today, int $days, int $lagDays): Period
    {
        $end = $today->setTime(0, 0)->modify(sprintf('-%d days', max(1, $lagDays)));
        $start = $end->modify(sprintf('-%d days', max(1, $days) - 1));

        return new Period($start, $end);
    }
}
