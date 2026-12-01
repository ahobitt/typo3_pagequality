<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Tests\Unit\Analytics;

use Ahobitt\PageQuality\Analytics\CompletenessPolicy;
use Ahobitt\PageQuality\Analytics\Model\PageMetrics;
use Ahobitt\PageQuality\Analytics\Model\Period;
use Ahobitt\PageQuality\Analytics\Model\ProviderMetrics;
use Ahobitt\PageQuality\Enum\ProviderStatus;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class CompletenessPolicyTest extends UnitTestCase
{
    /**
     * The regression: after a run for Matomo alone, a run for Search Console
     * found a row without failures and skipped every page.
     */
    #[Test]
    public function aStoredMatomoRowDoesNotCompleteASearchConsoleRun(): void
    {
        $existing = $this->row(['matomo' => new ProviderMetrics(ProviderStatus::Ok)]);

        self::assertFalse((new CompletenessPolicy())->isComplete($existing, ['search-console']));
    }

    /**
     * Stored while switched off, switched on since: fetch it.
     */
    #[Test]
    public function aProviderSwitchedOnLaterIsFetched(): void
    {
        $existing = $this->row(['matomo' => new ProviderMetrics(ProviderStatus::Ok), 'search-console' => ProviderMetrics::disabled()]);

        self::assertFalse((new CompletenessPolicy())->isComplete($existing, ['matomo', 'search-console']));
    }

    #[Test]
    public function aFailedProviderIsRetried(): void
    {
        self::assertFalse((new CompletenessPolicy())->isComplete($this->row(['matomo' => ProviderMetrics::failed('down')]), ['matomo']));
    }

    /**
     * No data and not returned are final: asking again gives the same answer.
     */
    #[Test]
    public function finalOutcomesAreNotAskedAgain(): void
    {
        $existing = $this->row([
            'matomo' => new ProviderMetrics(ProviderStatus::NoData),
            'search-console' => new ProviderMetrics(ProviderStatus::NotReturned),
        ]);

        self::assertTrue((new CompletenessPolicy())->isComplete($existing, ['matomo', 'search-console']));
    }

    #[Test]
    public function withoutAStoredRowNothingIsComplete(): void
    {
        self::assertFalse((new CompletenessPolicy())->isComplete(null, ['matomo']));
    }

    /**
     * @param array<string, ProviderMetrics> $providers
     */
    private function row(array $providers): PageMetrics
    {
        return new PageMetrics(20, 1, 'https://x/', new Period(new \DateTimeImmutable('2026-08-27'), new \DateTimeImmutable('2026-09-23')), $providers, 1790000000);
    }
}
