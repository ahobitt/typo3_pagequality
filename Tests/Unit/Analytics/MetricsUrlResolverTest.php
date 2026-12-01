<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Tests\Unit\Analytics;

use Ahobitt\PageQuality\Analytics\MetricsUrlResolver;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class MetricsUrlResolverTest extends UnitTestCase
{
    #[Test]
    public function aCurrentReportsAddressIsReused(): void
    {
        self::assertTrue($this->current(['resolved_url' => 'https://x/studium', 'page_tstamp' => 1000], 1000));
    }

    /**
     * The slug changed and that night's analysis failed: the stored report
     * still names the old address. Reusing it would file the old URL's
     * figures under the page's new one.
     */
    #[Test]
    public function anOutdatedReportsAddressIsNotReused(): void
    {
        self::assertFalse($this->current(['resolved_url' => 'https://x/studium-alt', 'page_tstamp' => 1000], 2000));
    }

    #[Test]
    public function aReportWithoutAddressIsNotReused(): void
    {
        self::assertFalse($this->current(['resolved_url' => '', 'page_tstamp' => 3000], 1000));
        self::assertFalse($this->current([], 0));
    }

    /**
     * @param array<string, mixed> $record
     */
    private function current(array $record, int $pageChangedAt): bool
    {
        return (new \ReflectionClass(MetricsUrlResolver::class))
            ->newInstanceWithoutConstructor()
            ->isStoredReportCurrent($record, $pageChangedAt);
    }
}
