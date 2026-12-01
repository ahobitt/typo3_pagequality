<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Tests\Unit\Analytics;

use Ahobitt\PageQuality\Analytics\TrendCalculator;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class TrendCalculatorTest extends UnitTestCase
{
    #[Test]
    public function countsChangeInPercent(): void
    {
        self::assertEqualsWithDelta(12.0, (new TrendCalculator())->percentChange(112, 100), 0.001);
        self::assertEqualsWithDelta(-50.0, (new TrendCalculator())->percentChange(50, 100), 0.001);
    }

    /**
     * No division by zero: a page that had nothing before is new.
     */
    #[Test]
    public function aPageWithoutPreviousValueIsNew(): void
    {
        self::assertNull((new TrendCalculator())->percentChange(5, 0));
        self::assertSame(0.0, (new TrendCalculator())->percentChange(0, 0));
    }

    /**
     * From 2 % to 3 % is one percentage point, not "+50 %".
     */
    #[Test]
    public function ratesChangeInPercentagePoints(): void
    {
        self::assertEqualsWithDelta(1.0, (new TrendCalculator())->pointChange(0.03, 0.02), 0.0001);
    }

    /**
     * A smaller position is better, so the sign is flipped.
     */
    #[Test]
    public function positionImprovesWhenTheNumberFalls(): void
    {
        self::assertSame(4.0, (new TrendCalculator())->positionChange(8.0, 12.0));
        self::assertSame(-4.0, (new TrendCalculator())->positionChange(9.0, 5.0));
        self::assertNull((new TrendCalculator())->positionChange(8.0, 0.0));
    }
}
