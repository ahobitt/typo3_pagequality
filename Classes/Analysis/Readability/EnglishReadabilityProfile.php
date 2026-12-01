<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analysis\Readability;

/**
 * English readability, scored with the original Flesch Reading Ease formula.
 *
 * Relevant for the English pages of a bilingual university site, which were
 * previously left unrated entirely - a page nobody can follow excludes readers
 * whatever language it is written in.
 */
final readonly class EnglishReadabilityProfile implements ReadabilityProfileInterface
{
    /**
     * @var list<string>
     */
    private const ABBREVIATIONS = [
        'e.g.', 'i.e.', 'etc.', 'cf.', 'vs.', 'approx.', 'incl.', 'excl.',
        'Mr.', 'Mrs.', 'Ms.', 'Dr.', 'Prof.', 'St.', 'Jr.', 'Sr.',
        'No.', 'Fig.', 'Vol.', 'Ed.', 'p.', 'pp.', 'Inc.', 'Ltd.', 'Dept.',
    ];

    public function supportsLanguage(string $languageTag): bool
    {
        return strtolower(explode('-', trim($languageTag))[0]) === 'en';
    }

    public function getAbbreviations(): array
    {
        return self::ABBREVIATIONS;
    }

    /**
     * The established English heuristic: strip a silent ending, then count
     * vowel groups. "university" gives 5, "made" gives 1, "the" gives 1.
     */
    public function countSyllables(string $word): int
    {
        $word = strtolower((string)preg_replace('/[^a-z]/i', '', $word));

        if ($word === '') {
            return 1;
        }

        if (strlen($word) <= 3) {
            return 1;
        }

        $word = (string)preg_replace('/(?:[^laeiouy]es|[^laeiouy]e)$/', '', $word);
        $word = (string)preg_replace('/^y/', '', $word);

        return max(1, (int)preg_match_all('/[aeiouy]{1,2}/', $word));
    }

    public function calculateScore(float $averageSentenceLength, float $averageSyllablesPerWord): int
    {
        // Flesch Reading Ease
        return (int)round(max(0.0, min(
            100.0,
            206.835 - 1.015 * $averageSentenceLength - 84.6 * $averageSyllablesPerWord,
        )));
    }
}
