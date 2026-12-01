<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Tests\Unit\Analysis;

use Ahobitt\PageQuality\Analysis\ScoreCalculator;
use Ahobitt\PageQuality\Enum\Dimension;
use Ahobitt\PageQuality\Enum\Severity;
use Ahobitt\PageQuality\Model\CheckResult;
use Ahobitt\PageQuality\Model\EditTarget;
use Ahobitt\PageQuality\Model\PageReport;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class StoredReportTest extends UnitTestCase
{
    #[Test]
    public function aReportSurvivesStorageAndRetrieval(): void
    {
        $original = new PageReport(
            pageUid: 12,
            languageId: 0,
            pageTimestamp: 1700000000,
            results: [
                CheckResult::create(
                    'seo.pageTitle',
                    Dimension::Seo,
                    Severity::Problem,
                    'check.seo.pageTitle.missing',
                    ['17', '120'],
                    EditTarget::pageProperties(12, 'title'),
                    weight: 3,
                ),
            ],
            scores: ['seo' => 40, 'geo' => 80, 'accessibility' => 90],
        );

        $restored = PageReport::fromStoredRecord([
            'page_uid' => 12,
            'sys_language_uid' => 0,
            'page_tstamp' => 1700000000,
            'score_seo' => 40,
            'score_geo' => 80,
            'score_accessibility' => 90,
            'results' => json_encode($original->toArray()),
        ]);

        self::assertCount(1, $restored->results);
        self::assertSame('seo.pageTitle', $restored->results[0]->checkIdentifier);
        self::assertSame(Severity::Problem, $restored->results[0]->severity);
        self::assertSame(['17', '120'], $restored->results[0]->messageArguments);
        self::assertSame(3, $restored->results[0]->weight);
        self::assertNotNull($restored->results[0]->editTarget);
        self::assertSame('pages', $restored->results[0]->editTarget->table);
        // The field travelled to the database and has to come back with it.
        self::assertSame('title', $restored->results[0]->editTarget->field);
        self::assertSame(40, $restored->getScore(Dimension::Seo));
    }

    /**
     * Whether a report came from a preview decides whether the module tells the
     * editor that the page is not public yet - that must survive storage too.
     */
    #[Test]
    public function thePreviewFlagSurvivesStorage(): void
    {
        self::assertTrue(PageReport::fromStoredRecord(['rendered_from_preview' => 1])->renderedFromPreview);
        self::assertFalse(PageReport::fromStoredRecord(['rendered_from_preview' => 0])->renderedFromPreview);
    }

    #[Test]
    public function malformedEntriesAreDroppedRatherThanGuessedAt(): void
    {
        $restored = PageReport::fromStoredRecord([
            'page_uid' => 1,
            'results' => json_encode([
                ['checkIdentifier' => 'a.b', 'dimension' => 'seo', 'severity' => 'ok', 'messageKey' => 'k'],
                ['checkIdentifier' => 'a.c', 'dimension' => 'nonsense', 'severity' => 'ok', 'messageKey' => 'k'],
                ['severity' => 'ok'],
            ]),
        ]);

        self::assertCount(1, $restored->results);
    }

    #[Test]
    public function brokenResultsAreNotStoredAsUnreadable(): void
    {
        self::assertSame([], PageReport::fromStoredRecord(['results' => 'not json'])->results);
    }

    /**
     * The dangerous case: if every check in a dimension breaks technically,
     * the score must not come out as a perfect 100.
     */
    #[Test]
    public function aDimensionWithOnlyFailedChecksIsMarkedUnreliable(): void
    {
        $report = new PageReport(
            pageUid: 1,
            languageId: 0,
            pageTimestamp: 0,
            results: [
                CheckResult::create('a.b', Dimension::Accessibility, Severity::Error, 'check.failed'),
            ],
            scores: (new ScoreCalculator())->calculate([
                CheckResult::create('a.b', Dimension::Accessibility, Severity::Error, 'check.failed'),
            ]),
        );

        self::assertSame(100, $report->getScore(Dimension::Accessibility));
        self::assertFalse($report->isDimensionReliable(Dimension::Accessibility));
        self::assertTrue($report->isDimensionReliable(Dimension::Seo));
    }
}
