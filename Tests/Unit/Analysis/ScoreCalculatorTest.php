<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Tests\Unit\Analysis;

use Ahobitt\PageQuality\Analysis\ScoreCalculator;
use Ahobitt\PageQuality\Enum\Dimension;
use Ahobitt\PageQuality\Enum\Severity;
use Ahobitt\PageQuality\Model\CheckResult;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ScoreCalculatorTest extends UnitTestCase
{
    #[Test]
    public function aDimensionWithoutApplicableResultsScoresFull(): void
    {
        $subject = new ScoreCalculator();

        $scores = $subject->calculate([
            $this->makeResult(Dimension::Accessibility, Severity::NotApplicable),
        ]);

        self::assertSame(100, $scores[Dimension::Accessibility->value]);
    }

    #[Test]
    public function noticesCountAsHalfAProblem(): void
    {
        $subject = new ScoreCalculator();

        $scores = $subject->calculate([
            $this->makeResult(Dimension::Seo, Severity::Ok),
            $this->makeResult(Dimension::Seo, Severity::Notice),
        ]);

        self::assertSame(75, $scores[Dimension::Seo->value]);
    }

    #[Test]
    public function weightsAreRespected(): void
    {
        $subject = new ScoreCalculator();

        $scores = $subject->calculate([
            $this->makeResult(Dimension::Geo, Severity::Problem, weight: 3),
            $this->makeResult(Dimension::Geo, Severity::Ok, weight: 1),
        ]);

        self::assertSame(25, $scores[Dimension::Geo->value]);
    }

    #[Test]
    public function notApplicableResultsAreExcludedInsteadOfCountedAsPassed(): void
    {
        $subject = new ScoreCalculator();

        $scores = $subject->calculate([
            $this->makeResult(Dimension::Accessibility, Severity::Problem),
            $this->makeResult(Dimension::Accessibility, Severity::NotApplicable),
        ]);

        self::assertSame(0, $scores[Dimension::Accessibility->value]);
    }

    /**
     * @param int<1, max> $weight
     */
    private function makeResult(Dimension $dimension, Severity $severity, int $weight = 1): CheckResult
    {
        return CheckResult::create('test.check', $dimension, $severity, 'check.test', weight: $weight);
    }
}
