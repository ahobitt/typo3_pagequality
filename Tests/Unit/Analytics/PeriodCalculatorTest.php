<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Tests\Unit\Analytics;

use Ahobitt\PageQuality\Analytics\PeriodCalculator;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class PeriodCalculatorTest extends UnitTestCase
{
    /**
     * The example from the specification: 28 days ending yesterday.
     */
    #[Test]
    public function theSpecifiedExampleIsReproduced(): void
    {
        $period = PeriodCalculator::calculate(new \DateTimeImmutable('2026-09-26'), 28, 1);

        self::assertSame(['2026-08-29', '2026-09-25'], [$period->getStart(), $period->getEnd()]);
        self::assertSame(['2026-08-01', '2026-08-28'], [$period->previous()->getStart(), $period->previous()->getEnd()]);
        self::assertSame(28, $period->getDays());
        self::assertSame(28, $period->previous()->getDays());
    }

    /**
     * Search Console publishes two to three days late; the default leaves room
     * for that so the last days of the period are not systematically low.
     */
    #[Test]
    public function theDefaultDelayEndsThreeDaysAgo(): void
    {
        self::assertSame('2026-09-23', PeriodCalculator::calculate(new \DateTimeImmutable('2026-09-26'), 28, 3)->getEnd());
    }

    #[Test]
    public function periodsJoinWithoutAGap(): void
    {
        $period = PeriodCalculator::calculate(new \DateTimeImmutable('2026-09-26'), 28, 3);

        self::assertSame($period->getStart(), $period->previous()->end->modify('+1 day')->format('Y-m-d'));
    }

    #[Test]
    public function aDaylightSavingChangeDoesNotShortenThePeriod(): void
    {
        self::assertSame(28, PeriodCalculator::calculate(new \DateTimeImmutable('2026-03-30'), 28, 1)->getDays());
    }

    #[Test]
    public function theTimeOfDayIsIgnored(): void
    {
        self::assertSame('2026-09-25', PeriodCalculator::calculate(new \DateTimeImmutable('2026-09-26 23:59'), 28, 1)->getEnd());
    }
}
