<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analysis;

use Ahobitt\PageQuality\Analysis\Readability\ReadabilityProfileInterface;
use Ahobitt\PageQuality\Model\ReadabilityResult;

/**
 * Readability for running prose, in whatever language a profile exists for.
 *
 * Splitting sentences and words is the same everywhere; syllables,
 * abbreviations and the score formula come from the language profile.
 *
 * Both are heuristics. They are accurate enough to tell a readable page from an
 * unreadable one, and not accurate enough to argue over two points of score -
 * which is why the checks built on this report ranges and name the offending
 * sentence rather than presenting the number as a verdict.
 */
final readonly class ReadabilityAnalyzer
{
    private const LONG_SENTENCE_WORDS = 25;

    /**
     * A fragment shorter than this is not a sentence but the tail of an
     * ordinal that was split off - "am 1." / "Oktober statt." - and is joined
     * back onto its predecessor.
     */
    private const MINIMUM_FRAGMENT_WORDS = 3;

    private const PROTECTED_DOT = "\u{E000}";

    /**
     * @param iterable<ReadabilityProfileInterface> $profiles
     */
    public function __construct(private iterable $profiles) {}

    public function supportsLanguage(string $languageTag): bool
    {
        return $this->findProfile($languageTag) !== null;
    }

    /**
     * Analyses running text that arrives block by block.
     *
     * A list item or a paragraph without a closing full stop is still a unit of
     * its own, so each block is terminated before the blocks are joined.
     * Without this, two neighbouring blocks merge into one very long sentence.
     *
     * @param list<string> $blocks
     */
    public function analyseBlocks(array $blocks, string $languageTag): ReadabilityResult
    {
        $terminated = array_map(
            static fn(string $block): string
                => preg_match('/[.!?:…]$/u', $block) === 1 ? $block : $block . '.',
            $blocks,
        );

        return $this->analyse(implode(' ', $terminated), $languageTag);
    }

    public function analyse(string $text, string $languageTag): ReadabilityResult
    {
        $profile = $this->findProfile($languageTag);
        if ($profile === null) {
            return new ReadabilityResult(0, 0, 0.0, 0.0, 0, [], '', 0);
        }

        $sentences = $this->splitIntoSentences($text, $profile);
        $words = $this->splitIntoWords($text);

        $sentenceCount = count($sentences);
        $wordCount = count($words);

        if ($sentenceCount === 0 || $wordCount === 0) {
            return new ReadabilityResult(0, 0, 0.0, 0.0, 0, [], '', 0);
        }

        $syllableCount = 0;
        foreach ($words as $word) {
            $syllableCount += $profile->countSyllables($word);
        }

        $averageSentenceLength = $wordCount / $sentenceCount;
        $averageSyllablesPerWord = $syllableCount / $wordCount;

        $longSentences = [];
        $longestSentence = '';
        $longestSentenceWordCount = 0;

        foreach ($sentences as $sentence) {
            $sentenceWordCount = count($this->splitIntoWords($sentence));

            if ($sentenceWordCount > self::LONG_SENTENCE_WORDS) {
                $longSentences[] = $sentence;
            }

            if ($sentenceWordCount > $longestSentenceWordCount) {
                $longestSentenceWordCount = $sentenceWordCount;
                $longestSentence = $sentence;
            }
        }

        return new ReadabilityResult(
            sentenceCount: $sentenceCount,
            wordCount: $wordCount,
            averageSentenceLength: $averageSentenceLength,
            averageSyllablesPerWord: $averageSyllablesPerWord,
            score: $profile->calculateScore($averageSentenceLength, $averageSyllablesPerWord),
            longSentences: $longSentences,
            longestSentence: $longestSentence,
            longestSentenceWordCount: $longestSentenceWordCount,
        );
    }

    private function findProfile(string $languageTag): ?ReadabilityProfileInterface
    {
        foreach ($this->profiles as $profile) {
            if ($profile->supportsLanguage($languageTag)) {
                return $profile;
            }
        }

        return null;
    }

    /**
     * Sentences start with a capital letter, which makes the following
     * character a far better signal than the full stop alone. Ordinals and
     * known abbreviations are shielded beforehand.
     *
     * @return list<string>
     */
    private function splitIntoSentences(string $text, ReadabilityProfileInterface $profile): array
    {
        $shielded = $this->shieldNonTerminalDots($text, $profile);

        $parts = preg_split('/(?<=[.!?])\s+(?=[A-ZÄÖÜ"„(])/u', $shielded) ?: [];

        $sentences = [];
        foreach ($parts as $part) {
            $sentence = trim(str_replace(self::PROTECTED_DOT, '.', $part));

            if ($sentence === '' || preg_match('/\p{L}/u', $sentence) !== 1) {
                continue;
            }

            if ($sentences !== [] && count($this->splitIntoWords($sentence)) < self::MINIMUM_FRAGMENT_WORDS) {
                $sentences[count($sentences) - 1] .= ' ' . $sentence;

                continue;
            }

            $sentences[] = $sentence;
        }

        return $sentences;
    }

    private function shieldNonTerminalDots(string $text, ReadabilityProfileInterface $profile): string
    {
        foreach ($profile->getAbbreviations() as $abbreviation) {
            $text = str_replace($abbreviation, str_replace('.', self::PROTECTED_DOT, $abbreviation), $text);
        }

        // Only dots between digits, so "15.10.2026" stays one token while the
        // full stop that ends "... am 15.10.2026." still terminates a sentence.
        // Ordinals are handled after splitting, by rejoining short fragments.
        return (string)preg_replace('/(\d)\.(?=\d)/u', '$1' . self::PROTECTED_DOT, $text);
    }

    /**
     * @return list<string>
     */
    private function splitIntoWords(string $text): array
    {
        $parts = preg_split('/[^\p{L}\p{N}\-]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_filter(
            $parts,
            static fn(string $word): bool => preg_match('/\p{L}/u', $word) === 1,
        ));
    }
}
