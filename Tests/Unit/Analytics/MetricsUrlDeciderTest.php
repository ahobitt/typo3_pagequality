<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Tests\Unit\Analytics;

use Ahobitt\PageQuality\Analytics\MetricsUrlDecider;
use Ahobitt\PageQuality\Analytics\UrlNormalizer;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class MetricsUrlDeciderTest extends UnitTestCase
{
    private MetricsUrlDecider $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->subject = new MetricsUrlDecider(new UrlNormalizer());
    }

    #[Test]
    public function withoutCanonicalBothSourcesUseTheResolvedAddress(): void
    {
        $urls = $this->subject->decide('https://www.uni-erfurt.de/studium/lehramt/', '');

        self::assertSame('https://www.uni-erfurt.de/studium/lehramt/', $urls->visitedUrl);
        self::assertSame('https://www.uni-erfurt.de/studium/lehramt/', $urls->searchUrl);
        self::assertFalse($urls->canonicalPointsElsewhere);
    }

    /**
     * Search Console groups by canonical, Matomo by the address opened.
     */
    #[Test]
    public function aSelfReferencingCanonicalIsUsedForSearch(): void
    {
        $urls = $this->subject->decide('https://www.uni-erfurt.de/studium/lehramt/', 'https://www.uni-erfurt.de/studium/lehramt');

        self::assertSame('https://www.uni-erfurt.de/studium/lehramt/', $urls->visitedUrl);
        self::assertSame('https://www.uni-erfurt.de/studium/lehramt', $urls->searchUrl);
    }

    /**
     * Google attributes the search data to the canonical target. Taking it
     * over here would count the same impressions twice.
     */
    #[Test]
    public function aCanonicalPointingElsewhereIsNotTakenOver(): void
    {
        $urls = $this->subject->decide('https://www.uni-erfurt.de/studium/lehramt-alt', 'https://www.uni-erfurt.de/studium/lehramt');

        self::assertSame('https://www.uni-erfurt.de/studium/lehramt-alt', $urls->searchUrl);
        self::assertTrue($urls->canonicalPointsElsewhere);
    }

    #[Test]
    public function aRelativeCanonicalIsMadeAbsolute(): void
    {
        self::assertSame(
            'https://www.uni-erfurt.de/studium/lehramt',
            $this->subject->decide('https://www.uni-erfurt.de/studium/lehramt', '/studium/lehramt')->searchUrl,
        );
    }
}
