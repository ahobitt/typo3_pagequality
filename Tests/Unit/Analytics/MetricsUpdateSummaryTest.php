<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Tests\Unit\Analytics;

use Ahobitt\PageQuality\Analytics\Model\MetricsUpdateSummary;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class MetricsUpdateSummaryTest extends UnitTestCase
{
    /**
     * The regression: a disabled provider ended the check early, so a job
     * whose only active provider failed completely reported success.
     */
    #[Test]
    public function theOnlyActiveProviderFailingIsAFailureDespiteADisabledOne(): void
    {
        self::assertTrue($this->summary(['matomo' => ['error' => 100], 'search-console' => ['disabled' => 100]])->hasOnlyFailures());
    }

    #[Test]
    public function oneWorkingProviderIsNotAFailure(): void
    {
        self::assertFalse($this->summary(['matomo' => ['ok' => 100], 'search-console' => ['error' => 100]])->hasOnlyFailures());
    }

    #[Test]
    public function missingDataIsNotAFailure(): void
    {
        self::assertFalse($this->summary(['matomo' => ['no_data' => 100]])->hasOnlyFailures());
    }

    #[Test]
    public function withoutAnyActiveProviderThereIsNothingThatFailed(): void
    {
        self::assertFalse($this->summary(['matomo' => ['disabled' => 5]])->hasOnlyFailures());
        self::assertFalse($this->summary([])->hasOnlyFailures());
    }

    /**
     * @param array<string, array<string, int>> $counts
     */
    private function summary(array $counts): MetricsUpdateSummary
    {
        return new MetricsUpdateSummary(null, 0, 0, $counts, [], []);
    }
}
