<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Tests\Unit\Analysis;

use Ahobitt\PageQuality\Analysis\JsonLdWalker;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class JsonLdWalkerTest extends UnitTestCase
{
    private JsonLdWalker $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->subject = new JsonLdWalker();
    }

    /**
     * The common wrapper. Looking only at the top level reported a perfectly
     * well described page as untyped.
     */
    #[Test]
    public function typesInsideAGraphAreFound(): void
    {
        $blocks = [[
            '@context' => 'https://schema.org',
            '@graph' => [
                ['@type' => 'Organization'],
                ['@type' => 'WebPage'],
            ],
        ]];

        self::assertSame(['Organization', 'WebPage'], $this->subject->collectTypes($blocks));
    }

    #[Test]
    public function typesInNestedEntitiesAreFound(): void
    {
        $blocks = [[
            '@type' => 'Course',
            'hasCourseInstance' => ['@type' => 'CourseInstance'],
        ]];

        self::assertSame(['Course', 'CourseInstance'], $this->subject->collectTypes($blocks));
    }

    #[Test]
    public function multipleTypesOnOneNodeAreFound(): void
    {
        self::assertSame(['Place', 'Organization'], $this->subject->collectTypes([['@type' => ['Place', 'Organization']]]));
    }

    #[Test]
    public function propertiesInsideAGraphAreFound(): void
    {
        $blocks = [['@graph' => [['@type' => 'WebPage', 'dateModified' => '2026-09-01']]]];

        self::assertTrue($this->subject->hasAnyProperty($blocks, ['dateModified', 'datePublished']));
        self::assertFalse($this->subject->hasAnyProperty($blocks, ['startDate']));
    }

    #[Test]
    public function collectedPropertiesCarryTheTypeOfTheirOwnNode(): void
    {
        $blocks = [[
            '@type' => 'Course',
            'hasCourseInstance' => ['@type' => 'CourseInstance', 'startDate' => '2026-04-07'],
        ]];

        $found = $this->subject->collectProperties($blocks, ['startDate']);

        self::assertCount(1, $found);
        self::assertSame('CourseInstance', $found[0]['type']);
        self::assertSame('2026-04-07', $found[0]['value']);
    }

    #[Test]
    public function anUntypedNodeInheritsTheTypeAboveIt(): void
    {
        $blocks = [['@type' => 'Event', 'offers' => ['validFrom' => '2026-01-01']]];

        self::assertSame('Event', $this->subject->collectProperties($blocks, ['validFrom'])[0]['type']);
    }
}
