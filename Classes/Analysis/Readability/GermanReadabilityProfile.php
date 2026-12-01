<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analysis\Readability;

/**
 * German readability, scored with the Amstad adaptation of Flesch Reading Ease.
 *
 * The English original is calibrated for a language with much shorter words and
 * rates ordinary German prose as unreadable.
 */
final readonly class GermanReadabilityProfile implements ReadabilityProfileInterface
{
    /**
     * @var list<string>
     */
    private const ABBREVIATIONS = [
        'z. B.', 'z.B.', 'd. h.', 'd.h.', 'u. a.', 'u.a.', 'u. U.', 'i. d. R.',
        'bzw.', 'ca.', 'ggf.', 'inkl.', 'exkl.', 'evtl.', 'etc.', 'usw.', 'vgl.',
        'Nr.', 'Abs.', 'Art.', 'Bd.', 'Hrsg.', 'Aufl.', 'Kap.',
        'Dr.', 'Prof.', 'Dipl.', 'M.', 'B.', 'St.', 'Tel.',
    ];

    public function supportsLanguage(string $languageTag): bool
    {
        $primary = strtolower(explode('-', trim($languageTag))[0]);

        // An empty tag means the site language could not be resolved; German is
        // assumed, matching the rest of the extension.
        return $primary === '' || $primary === 'de';
    }

    public function getAbbreviations(): array
    {
        return self::ABBREVIATIONS;
    }

    /**
     * Counts vowel groups, which handles German diphthongs correctly by
     * construction: "eu", "ie" and "au" are contiguous and count once.
     */
    public function countSyllables(string $word): int
    {
        $groups = preg_match_all('/[aeiouyäöü]+/u', mb_strtolower($word));

        return max(1, (int)$groups);
    }

    public function calculateScore(float $averageSentenceLength, float $averageSyllablesPerWord): int
    {
        // Amstad: 180 - average sentence length - 58.5 * syllables per word
        return (int)round(max(0.0, min(
            100.0,
            180 - $averageSentenceLength - 58.5 * $averageSyllablesPerWord,
        )));
    }
}
