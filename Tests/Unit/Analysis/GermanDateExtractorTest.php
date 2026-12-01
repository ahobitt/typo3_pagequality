<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Tests\Unit\Analysis;

use Ahobitt\PageQuality\Analysis\GermanDateExtractor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class GermanDateExtractorTest extends UnitTestCase
{
    /**
     * @return array<string, array{0: string, 1: string, 2: bool}>
     */
    public static function textDateProvider(): array
    {
        return [
            'numeric with year' => ['Beginn am 1.10.2026.', '2026-10-01', true],
            'padded numeric' => ['Vom 01.10.2026 bis 31.03.2027', '2027-03-31', true],
            'spelled out month' => ['Frist: 15. Oktober 2026', '2026-10-15', true],
            'abbreviated month' => ['Semesterstart 1. Okt. 2026', '2026-10-01', true],
            'iso notation' => ['Stichtag 2026-10-15', '2026-10-15', true],
            'day and month only' => ['Anmeldung bis zum 15.10.', '2026-10-15', true],
            'spelled out without year' => ['Die Frist endet am 15. Oktober.', '2026-10-15', true],
            'different date' => ['Beginn am 1.10.2026.', '2026-10-15', false],
            'no date at all' => ['Ein Text ohne jede Datumsangabe.', '2026-10-15', false],
            'version numbers are not dates' => ['Preis 1.10 Euro, Version 2.5.1', '2026-10-01', false],
        ];
    }

    #[Test]
    #[DataProvider('textDateProvider')]
    public function datesAreRecognisedInGermanProse(string $text, string $isoDate, bool $expected): void
    {
        self::assertSame($expected, (new GermanDateExtractor())->extract($text)->contains($isoDate));
    }

    /**
     * A numbered outline item must not swallow the date that follows it. The
     * month-name pattern matches "10. Modulbeschreibung" first, and only
     * releases it again because the word is not a month.
     */
    #[Test]
    public function aFailedMonthGuessDoesNotConsumeTheDate(): void
    {
        $mentions = (new GermanDateExtractor())->extract('Gliederungspunkt 1.10. Modulbeschreibung');

        self::assertTrue($mentions->contains('2026-10-01'));
    }

    #[Test]
    public function aTextWithoutDatesYieldsAnEmptySet(): void
    {
        self::assertTrue((new GermanDateExtractor())->extract('Kein Datum weit und breit.')->isEmpty());
    }
}
