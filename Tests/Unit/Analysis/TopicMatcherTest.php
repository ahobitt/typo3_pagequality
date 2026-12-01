<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Tests\Unit\Analysis;

use Ahobitt\PageQuality\Analysis\TopicMatcher;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class TopicMatcherTest extends UnitTestCase
{
    /**
     * @return array<string, array{0: string, 1: string, 2: string, 3: bool}>
     */
    public static function matchProvider(): array
    {
        return [
            'exact phrase' => ['Lehramt studieren', 'Lehramt studieren in Erfurt', 'de', true],
            'word order does not matter' => ['Lehramt studieren', 'Studieren Sie Lehramt', 'de', true],
            // German compounds are the reason for prefix matching.
            'compound' => ['Lehramt', 'Das Lehramtsstudium', 'de', true],
            'plural topic finds singular' => ['Studiengänge', 'Unser Studiengang', 'de', true],
            'singular topic finds plural' => ['Studiengang', 'Alle Studiengänge', 'de', true],
            'umlauts' => ['Prüfung', 'Das Prüfungsamt', 'de', true],
            'stop words are ignored' => ['Studieren an der Uni', 'Studieren Sie hier, an unserer Uni', 'de', true],
            'every significant word is required' => ['Master Staatswissenschaften', 'Staatswissenschaften (M.A.)', 'de', false],
            // Studium and studieren share only "studi"; a stem that short would
            // also match Studie and Studio.
            'related but different words do not match' => ['Lehramt studieren', 'Studium Lehramt', 'de', false],
            'unrelated text' => ['Bewerbung', 'Anmeldung zur Prüfung', 'de', false],
            'empty topic' => ['', 'anything', 'de', false],
            'english plural' => ['degree programmes', 'Our degree programme', 'en', true],
            'english stop words' => ['University of Erfurt', 'Erfurt University', 'en', true],
        ];
    }

    #[Test]
    #[DataProvider('matchProvider')]
    public function topicsAreFoundInText(string $topic, string $text, string $language, bool $expected): void
    {
        self::assertSame($expected, (new TopicMatcher())->matches($topic, $text, $language));
    }

    #[Test]
    public function shortWordsAreNotStemmedAway(): void
    {
        self::assertSame(['tage'], (new TopicMatcher())->significantStems('Tage', 'de'));
    }
}
