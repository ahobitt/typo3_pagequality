<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Tests\Functional\Analytics;

use Ahobitt\PageQuality\Analytics\Model\PageMetrics;
use Ahobitt\PageQuality\Analytics\Model\Period;
use Ahobitt\PageQuality\Analytics\Model\ProviderMetrics;
use Ahobitt\PageQuality\Domain\Repository\PageMetricsRepository;
use Ahobitt\PageQuality\Enum\ProviderStatus;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Persistence against a real database - the partial write guarantee in
 * particular, which a unit test can only approximate.
 */
final class PageMetricsRepositoryTest extends FunctionalTestCase
{
    /**
     * EXT:seo is a hard requirement in composer.json; the testing framework
     * refuses to set up the instance without it.
     */
    protected array $coreExtensionsToLoad = ['typo3/cms-seo'];

    protected array $testExtensionsToLoad = ['ahobitt/pagequality'];

    private const PAGE = 'https://www.uni-erfurt.de/studium/lehramt';

    #[Test]
    public function aRunForOneProviderKeepsTheOtherProvidersFigures(): void
    {
        $repository = $this->get(PageMetricsRepository::class);

        $repository->save($this->metrics(1, [
            'matomo' => $this->matomo(1000),
            'search-console' => new ProviderMetrics(ProviderStatus::Ok, ['clicks' => 2140, 'impressions' => 38500, 'ctr' => 0.0556, 'position' => 8.3]),
        ]));
        $repository->save($this->metrics(1, ['matomo' => $this->matomo(1100)]));

        $stored = $repository->findLatest(20, 1);

        self::assertNotNull($stored);

        self::assertSame(1100, $stored->get('matomo')?->value('pageviews'));
        self::assertSame(2140, $stored->get('search-console')?->value('clicks'));
    }

    /**
     * Each language version has figures of its own.
     */
    #[Test]
    public function languagesAreStoredSeparately(): void
    {
        $repository = $this->get(PageMetricsRepository::class);
        $repository->save($this->metrics(0, ['matomo' => $this->matomo(300)]));
        $repository->save($this->metrics(1, ['matomo' => $this->matomo(1000)]));

        self::assertSame(300, $repository->findLatest(20, 0)?->get('matomo')?->value('pageviews'));
        self::assertSame(1000, $repository->findLatest(20, 1)?->get('matomo')?->value('pageviews'));
    }

    #[Test]
    public function theNewestPeriodIsShownAndOlderOnesAreKept(): void
    {
        $repository = $this->get(PageMetricsRepository::class);
        $older = new Period(new \DateTimeImmutable('2026-07-30'), new \DateTimeImmutable('2026-08-26'));

        $repository->save(new PageMetrics(20, 1, self::PAGE, $older, ['matomo' => $this->matomo(700)], 1780000000));
        $repository->save($this->metrics(1, ['matomo' => $this->matomo(1000)]));

        self::assertSame(1000, $repository->findLatest(20, 1)?->get('matomo')?->value('pageviews'));
        self::assertSame(700, $repository->findForPeriod(20, 1, $older)?->get('matomo')?->value('pageviews'));
    }

    #[Test]
    public function aFailureIsStoredAsFailureNotAsZero(): void
    {
        $repository = $this->get(PageMetricsRepository::class);
        $repository->save($this->metrics(1, ['matomo' => ProviderMetrics::failed('Matomo could not be reached')]));

        $stored = $repository->findLatest(20, 1)?->get('matomo');

        self::assertNotNull($stored);

        self::assertSame(ProviderStatus::Error, $stored->status);
        self::assertSame('Matomo could not be reached', $stored->error);
        self::assertSame([], $stored->current);
    }

    /**
     * A Matomo-only run must not make older Search Console figures look fresh.
     */
    #[Test]
    public function eachProviderKeepsItsOwnTimestamp(): void
    {
        $repository = $this->get(PageMetricsRepository::class);
        $repository->save($this->metrics(1, [
            'matomo' => new ProviderMetrics(ProviderStatus::Ok, ['pageviews' => 1], [], false, '', [], 1790000000),
            'search-console' => new ProviderMetrics(ProviderStatus::Ok, ['clicks' => 1], [], false, '', [], 1790000000),
        ]));
        $repository->save($this->metrics(1, ['matomo' => new ProviderMetrics(ProviderStatus::Ok, ['pageviews' => 2], [], false, '', [], 1790600000)]));

        $stored = $repository->findLatest(20, 1);

        self::assertNotNull($stored);

        self::assertSame(1790600000, $stored->get('matomo')?->fetchedAt);
        self::assertSame(1790000000, $stored->get('search-console')?->fetchedAt);
    }

    #[Test]
    public function periodsBeyondTheRetentionAreRemoved(): void
    {
        $repository = $this->get(PageMetricsRepository::class);
        $old = new Period(new \DateTimeImmutable('2025-07-01'), new \DateTimeImmutable('2025-07-28'));
        $repository->save(new PageMetrics(20, 1, self::PAGE, $old, ['matomo' => $this->matomo(5)], 1750000000));
        $repository->save($this->metrics(1, ['matomo' => $this->matomo(1000)]));

        self::assertSame(1, $repository->deleteEndedBefore('2025-09-26'));
        self::assertNull($repository->findForPeriod(20, 1, $old));
        self::assertSame(1000, $repository->findLatest(20, 1)?->get('matomo')?->value('pageviews'));
    }

    /**
     * @param array<string, ProviderMetrics> $providers
     */
    private function metrics(int $languageId, array $providers): PageMetrics
    {
        return new PageMetrics(
            20,
            $languageId,
            self::PAGE,
            new Period(new \DateTimeImmutable('2026-08-27'), new \DateTimeImmutable('2026-09-23')),
            $providers,
            1790000000,
        );
    }

    private function matomo(int $pageviews): ProviderMetrics
    {
        return new ProviderMetrics(ProviderStatus::Ok, ['pageviews' => $pageviews, 'entries' => 1, 'avgTime' => 60], [], true);
    }
}
