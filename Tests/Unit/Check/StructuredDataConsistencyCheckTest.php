<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Tests\Unit\Check;

use Ahobitt\PageQuality\Analysis\GermanDateExtractor;
use Ahobitt\PageQuality\Analysis\JsonLdWalker;
use Ahobitt\PageQuality\Analysis\StructuredDateCollector;
use Ahobitt\PageQuality\Check\Geo\StructuredDataConsistencyCheck;
use Ahobitt\PageQuality\Enum\Severity;
use Ahobitt\PageQuality\Model\AnalysisContext;
use Ahobitt\PageQuality\Model\CheckResult;
use Ahobitt\PageQuality\Model\HtmlDocument;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Each case is a complete page in Fixtures/StructuredDataConsistency, readable
 * as the page it describes. Test pages with script elements live in fixture
 * files rather than in PHP strings; the README explains why ("Hinweis zu
 * Virenscannern").
 */
final class StructuredDataConsistencyCheckTest extends UnitTestCase
{
    private const FIXTURES = __DIR__ . '/Fixtures/StructuredDataConsistency/';

    private StructuredDataConsistencyCheck $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->subject = new StructuredDataConsistencyCheck(
            new StructuredDateCollector(new JsonLdWalker()),
            new GermanDateExtractor(),
        );
    }

    #[Test]
    public function aDeadlineDifferingFromTheTextIsAProblem(): void
    {
        $result = $this->check('deadline-differs');

        self::assertSame(Severity::Problem, $result->severity);
        self::assertSame('check.geo.structuredDataConsistency.contradiction', $result->messageKey);
        // Both sides are named so an editor can decide which one is wrong.
        self::assertSame(
            ['EducationalOccupationalProgram.applicationDeadline = 15.10.2026', '01.10.2026'],
            $result->messageArguments,
        );
    }

    #[Test]
    public function aMatchingDatePasses(): void
    {
        self::assertSame(Severity::Ok, $this->check('matching-date')->severity);
    }

    #[Test]
    public function aSpelledOutDateCountsAsAMatch(): void
    {
        self::assertSame(Severity::Ok, $this->check('spelled-out-date')->severity);
    }

    /**
     * Editors routinely write "bis zum 15.10." without a year. Demanding one
     * would produce noise rather than insight.
     */
    #[Test]
    public function aDateWithoutAYearCountsAsAMatch(): void
    {
        self::assertSame(Severity::Ok, $this->check('date-without-year')->severity);
    }

    #[Test]
    public function nestedInstancesAreInspected(): void
    {
        self::assertSame(Severity::Ok, $this->check('nested-instance')->severity);
    }

    /**
     * Publication metadata is rarely printed, so requiring it to be visible
     * would flag correct pages.
     */
    #[Test]
    public function publicationMetadataIsNotVerified(): void
    {
        self::assertSame(Severity::NotApplicable, $this->check('publication-metadata')->severity);
    }

    /**
     * A page showing no date at all probably just does not print it, which is a
     * milder defect than showing a date that contradicts the markup.
     */
    #[Test]
    public function aPageWithoutAnyVisibleDateIsOnlyANotice(): void
    {
        $result = $this->check('no-visible-date');

        self::assertSame(Severity::Notice, $result->severity);
        self::assertSame('check.geo.structuredDataConsistency.notVisible', $result->messageKey);
    }

    #[Test]
    public function aDateShownOnlyInAnInfoBoxStillCounts(): void
    {
        self::assertSame(Severity::Ok, $this->check('date-in-infobox')->severity);
    }

    /**
     * The fixture has no whitespace between its tags on purpose: minified
     * markup must not glue a date onto the following word.
     */
    #[Test]
    public function minifiedMarkupDoesNotHideDates(): void
    {
        self::assertSame(Severity::Ok, $this->check('minified')->severity);
    }

    private function check(string $fixture): CheckResult
    {
        $html = file_get_contents(self::FIXTURES . $fixture . '.html');
        self::assertIsString($html, sprintf('Fixture "%s" could not be read.', $fixture));

        return $this->subject->run(new AnalysisContext(
            pageUid: 1,
            languageId: 0,
            pageRecord: ['uid' => 1, 'tstamp' => 0],
            document: HtmlDocument::fromHtml($html),
            url: 'https://example.org/',
        ));
    }
}
