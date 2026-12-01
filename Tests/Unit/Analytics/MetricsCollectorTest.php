<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Tests\Unit\Analytics;

use Ahobitt\PageQuality\Analytics\AnalyticsProviderInterface;
use Ahobitt\PageQuality\Analytics\MetricsCollector;
use Ahobitt\PageQuality\Analytics\Model\MetricsTarget;
use Ahobitt\PageQuality\Analytics\Model\MetricsUrls;
use Ahobitt\PageQuality\Analytics\Model\PageMetrics;
use Ahobitt\PageQuality\Analytics\Model\Period;
use Ahobitt\PageQuality\Analytics\Model\ProviderResult;
use Ahobitt\PageQuality\Analytics\UrlNormalizer;
use Ahobitt\PageQuality\Enum\ProviderStatus;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class MetricsCollectorTest extends UnitTestCase
{
    private const PAGE = 'https://www.uni-erfurt.de/studium/lehramt';
    private const KEY = 'www.uni-erfurt.de/studium/lehramt';

    /**
     * The central guarantee: one broken source does not take the others down.
     */
    #[Test]
    public function aFailingProviderDoesNotStopTheOthers(): void
    {
        $metrics = $this->collect([
            $this->provider('matomo', ProviderResult::success(['www.uni-erfurt.de/studium/lehramt' => ['pageviews' => 1000]])),
            $this->provider('search-console', ProviderResult::failure('Google API down')),
        ]);

        $matomo = $metrics->get('matomo');
        $searchConsole = $metrics->get('search-console');
        self::assertNotNull($matomo);
        self::assertNotNull($searchConsole);

        self::assertSame(ProviderStatus::Ok, $matomo->status);
        self::assertSame(1000, $matomo->value('pageviews'));
        self::assertSame(ProviderStatus::Error, $searchConsole->status);
        self::assertSame('Google API down', $searchConsole->error);
    }

    #[Test]
    public function aThrowingProviderIsCaught(): void
    {
        $throwing = new class () implements AnalyticsProviderInterface {
            public function getIdentifier(): string
            {
                return 'broken';
            }
            public function isEnabled(): bool
            {
                return true;
            }
            public function selectUrl(MetricsUrls $urls): string
            {
                return $urls->visitedUrl;
            }
            public function fetch(array $urls, Period $period, bool $includeDetails = false): ProviderResult
            {
                throw new \LogicException('bug');
            }
        };

        self::assertSame(ProviderStatus::Error, $this->collect([$throwing])->get('broken')?->status);
    }

    /**
     * "No data" is a finding, "error" is not - they must never be confused.
     */
    #[Test]
    public function aPageMissingFromASuccessfulAnswerHasNoData(): void
    {
        self::assertSame(ProviderStatus::NoData, $this->collect([$this->provider('matomo', ProviderResult::success([]))])->get('matomo')?->status);
    }

    #[Test]
    public function aDisabledProviderIsNeverAsked(): void
    {
        $disabled = new class () implements AnalyticsProviderInterface {
            public function getIdentifier(): string
            {
                return 'off';
            }
            public function isEnabled(): bool
            {
                return false;
            }
            public function selectUrl(MetricsUrls $urls): string
            {
                return $urls->visitedUrl;
            }
            public function fetch(array $urls, Period $period, bool $includeDetails = false): ProviderResult
            {
                throw new \LogicException('must not be called');
            }
        };

        self::assertSame(ProviderStatus::Disabled, $this->collect([$disabled])->get('off')?->status);
    }

    /**
     * The regression: the comparison period was cut off at the row limit and
     * the page was beyond the cut. "Unknown" became "zero", the trend "new".
     */
    #[Test]
    public function aCutOffPreviousPeriodGivesNoComparison(): void
    {
        $metrics = $this->collect([$this->periodAware(
            ProviderResult::success([self::KEY => ['clicks' => 800]]),
            ProviderResult::success([], [], complete: false),
        )])->get('search-console');

        self::assertNotNull($metrics);

        self::assertSame(800, $metrics->value('clicks'));
        self::assertFalse($metrics->hasPrevious);
    }

    /**
     * A complete comparison period without the page: it truly had nothing.
     */
    #[Test]
    public function aCompletePreviousPeriodWithoutThePageMeansZero(): void
    {
        $metrics = $this->collect([$this->periodAware(
            ProviderResult::success([self::KEY => ['clicks' => 800]]),
            ProviderResult::success([]),
        )])->get('search-console');

        self::assertNotNull($metrics);

        self::assertTrue($metrics->hasPrevious);
        self::assertSame(0, $metrics->previousValue('clicks'));
    }

    /**
     * Cut off, but the page made it into the answer: comparable after all.
     */
    #[Test]
    public function aCutOffPreviousPeriodContainingThePageIsComparable(): void
    {
        $metrics = $this->collect([$this->periodAware(
            ProviderResult::success([self::KEY => ['clicks' => 800]]),
            ProviderResult::success([self::KEY => ['clicks' => 600]], [], complete: false),
        )])->get('search-console');

        self::assertNotNull($metrics);

        self::assertTrue($metrics->hasPrevious);
        self::assertSame(600, $metrics->previousValue('clicks'));
    }

    /**
     * Answers the current period with one result, the comparison with another.
     */
    private function periodAware(ProviderResult $current, ProviderResult $previous): AnalyticsProviderInterface
    {
        return new class ($current, $previous) implements AnalyticsProviderInterface {
            public function __construct(private ProviderResult $current, private ProviderResult $previous) {}
            public function getIdentifier(): string
            {
                return 'search-console';
            }
            public function isEnabled(): bool
            {
                return true;
            }
            public function selectUrl(MetricsUrls $urls): string
            {
                return $urls->searchUrl;
            }
            public function fetch(array $urls, Period $period, bool $includeDetails = false): ProviderResult
            {
                return $period->getEnd() === '2026-09-23' ? $this->current : $this->previous;
            }
        };
    }

    /**
     * @param list<AnalyticsProviderInterface> $providers
     */
    private function collect(array $providers): PageMetrics
    {
        $collector = new MetricsCollector($providers, new UrlNormalizer());
        $period = new Period(new \DateTimeImmutable('2026-08-27'), new \DateTimeImmutable('2026-09-23'));

        return $collector->collect([new MetricsTarget(20, 1, new MetricsUrls(self::PAGE, self::PAGE))], $period)[0];
    }

    /**
     * @param non-empty-string $identifier
     */
    private function provider(string $identifier, ProviderResult $result): AnalyticsProviderInterface
    {
        return new class ($identifier, $result) implements AnalyticsProviderInterface {
            /**
             * @param non-empty-string $identifier
             */
            public function __construct(private string $identifier, private ProviderResult $result) {}
            public function getIdentifier(): string
            {
                return $this->identifier;
            }
            public function isEnabled(): bool
            {
                return true;
            }
            public function selectUrl(MetricsUrls $urls): string
            {
                return $urls->visitedUrl;
            }
            public function fetch(array $urls, Period $period, bool $includeDetails = false): ProviderResult
            {
                return $this->result;
            }
        };
    }
}
