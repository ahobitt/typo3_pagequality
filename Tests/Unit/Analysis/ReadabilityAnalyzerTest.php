<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Tests\Unit\Analysis;

use Ahobitt\PageQuality\Analysis\Readability\EnglishReadabilityProfile;
use Ahobitt\PageQuality\Analysis\Readability\GermanReadabilityProfile;
use Ahobitt\PageQuality\Analysis\ReadabilityAnalyzer;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ReadabilityAnalyzerTest extends UnitTestCase
{
    private ReadabilityAnalyzer $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->subject = new ReadabilityAnalyzer([
            new GermanReadabilityProfile(),
            new EnglishReadabilityProfile(),
        ]);
    }

    #[Test]
    public function germanAndEnglishAreBothSupported(): void
    {
        self::assertTrue($this->subject->supportsLanguage('de-DE'));
        self::assertTrue($this->subject->supportsLanguage('en-GB'));
        // An unresolved site language falls back to German.
        self::assertTrue($this->subject->supportsLanguage(''));
        self::assertFalse($this->subject->supportsLanguage('fr'));
    }

    /**
     * Abbreviations, ordinals and dates must not be mistaken for sentence ends,
     * or the average sentence length collapses and an unreadable page passes.
     */
    #[Test]
    public function germanAbbreviationsOrdinalsAndDatesDoNotEndASentence(): void
    {
        $text = 'Die Prüfung findet am 1. Oktober statt. Bitte bringen Sie z. B. Ihren Ausweis mit. '
            . 'Weitere Infos finden Sie in Abs. 3 der Ordnung. Dr. Meier ist Ansprechpartner. '
            . 'Die Frist endet am 15.10.2026. Danach ist keine Anmeldung mehr möglich.';

        self::assertSame(6, $this->subject->analyse($text, 'de')->sentenceCount);
    }

    #[Test]
    public function englishAbbreviationsDoNotEndASentence(): void
    {
        $text = 'The exam takes place on 1 October. Please bring e.g. your student card. '
            . 'See No. 3 of the regulations. Dr. Miller is your contact. '
            . 'The deadline is 15.10.2026. After that no registration is possible.';

        self::assertSame(6, $this->subject->analyse($text, 'en')->sentenceCount);
    }

    #[Test]
    public function germanAdministrativeProseScoresBadly(): void
    {
        $text = str_repeat(
            'Die Immatrikulationsordnung der Universität Erfurt sieht vor, dass Studienbewerberinnen '
            . 'und Studienbewerber, die eine Hochschulzugangsberechtigung außerhalb der Bundesrepublik '
            . 'Deutschland erworben haben, vor der Einschreibung eine Anerkennungsentscheidung der '
            . 'zuständigen Stelle beibringen müssen. ',
            4,
        );

        $result = $this->subject->analyse($text, 'de');

        self::assertLessThan(30, $result->score);
        self::assertStringContainsString('Immatrikulationsordnung', $result->longestSentence);
    }

    #[Test]
    public function englishAdministrativeProseScoresBadly(): void
    {
        $text = str_repeat(
            'Applicants who have obtained their higher education entrance qualification outside the '
            . 'Federal Republic of Germany are required to submit a recognition decision issued by the '
            . 'responsible authority before enrolment can be completed. ',
            4,
        );

        $result = $this->subject->analyse($text, 'en');

        self::assertLessThan(40, $result->score);
        self::assertGreaterThan(20.0, $result->averageSentenceLength);
    }

    #[Test]
    public function plainEnglishScoresWell(): void
    {
        $text = str_repeat(
            'The course starts in October. You apply online. The portal opens in June. '
            . 'We are happy to help. Call us or send an email. ',
            6,
        );

        self::assertGreaterThanOrEqual(60, $this->subject->analyse($text, 'en')->score);
    }

    #[Test]
    public function plainGermanScoresWell(): void
    {
        $text = str_repeat(
            'Das Studium beginnt im Oktober. Sie bewerben sich online. Das Portal öffnet im Juni. '
            . 'Wir helfen Ihnen gern. Rufen Sie uns an. ',
            6,
        );

        self::assertGreaterThanOrEqual(50, $this->subject->analyse($text, 'de')->score);
    }

    /**
     * Paragraphs and list items rarely end in a full stop. Joined unterminated
     * they merge into one enormous sentence and the measurement is worthless.
     */
    #[Test]
    public function blocksAreTerminatedBeforeTheyAreJoined(): void
    {
        $result = $this->subject->analyseBlocks([
            'Das Studium beginnt im Oktober',
            'Die Bewerbung läuft über das Portal',
            'Das Portal öffnet im Juni',
        ], 'de');

        self::assertSame(3, $result->sentenceCount);
    }

    #[Test]
    public function anUnsupportedLanguageYieldsAnEmptyResult(): void
    {
        self::assertTrue($this->subject->analyse('Un texte en français assez long.', 'fr')->isTooShortToJudge());
    }
}
