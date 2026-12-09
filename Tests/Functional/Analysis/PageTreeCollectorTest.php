<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Tests\Functional\Analysis;

use Ahobitt\PageQuality\Analysis\PageTreeCollector;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The page tree walk behind both command line jobs.
 *
 * The regression: the walk only descended through standard pages, so the whole
 * section below a shortcut, a folder or a spacer never got a report - without
 * any message saying so.
 *
 * Fixture tree:
 *
 *   1 Startseite (standard)
 *   ├── 2 Studium (shortcut)
 *   │   └── 3 Studiengaenge (standard)       + 9, its English translation
 *   │       └── 10 Lehramt (standard)
 *   ├── 4 Ordner (folder)
 *   │   └── 5 Seite im Ordner (standard)
 *   ├── 6 Externer Link (link to external URL)
 *   ├── 7 Geloeschte Seite (deleted)
 *   │   └── 8 Unter geloeschter Seite (standard)
 *   ├── 11 Studiengang Lehramt (custom type 50, configured)
 *   │   └── 13 Unterseite des Studiengangs (standard)
 *   └── 12 Eigener Seitentyp ohne Konfiguration (custom type 77, not configured)
 */
final class PageTreeCollectorTest extends FunctionalTestCase
{
    /**
     * EXT:seo is a hard requirement in composer.json; the testing framework
     * refuses to set up the instance without it.
     */
    protected array $coreExtensionsToLoad = ['typo3/cms-seo'];

    protected array $testExtensionsToLoad = ['ahobitt/pagequality'];

    /**
     * Page type 50 stands for a site's own type that renders like a standard
     * page, such as a study programme.
     */
    protected array $configurationToUseInTestInstance = [
        'EXTENSIONS' => [
            'ue_pagequality' => [
                'analysis' => ['additionalPageTypes' => '50'],
            ],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/Fixtures/page-tree.csv');
    }

    #[Test]
    public function standardPagesBelowOtherPageTypesAreCollected(): void
    {
        self::assertEqualsCanonicalizing([1, 3, 5, 10, 11, 13], $this->get(PageTreeCollector::class)->collect(1, 4));
    }

    #[Test]
    public function everyLevelCountsTowardsTheDepth(): void
    {
        self::assertEqualsCanonicalizing([1, 3, 5, 11, 13], $this->get(PageTreeCollector::class)->collect(1, 2));
    }

    #[Test]
    public function aStartPageThatIsNoStandardPageIsSkippedButNotItsSection(): void
    {
        self::assertEqualsCanonicalizing([3, 10], $this->get(PageTreeCollector::class)->collect(2, 4));
    }

    #[Test]
    public function aCustomPageTypeIsCollectedOnlyWhenConfigured(): void
    {
        $collector = $this->get(PageTreeCollector::class);

        self::assertSame([11], $collector->collect(11, 0));
        self::assertSame([], $collector->collect(12, 0));
    }

    #[Test]
    public function anUnknownStartPageYieldsNothing(): void
    {
        self::assertSame([], $this->get(PageTreeCollector::class)->collect(999, 4));
    }
}
