<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analysis;

/**
 * Does a text mention the main topic of a page?
 *
 * Exact string matching is useless in German. "Lehramt" has to find
 * "Lehramtsstudium", "Studiengänge" has to find "Studiengang", and the order of
 * the words must not matter. The rule is therefore: every significant word of
 * the topic, reduced to a stem, has to begin some word of the text.
 *
 * Prefix matching is what makes compounds work - "bewerbung" begins
 * "bewerbungsfrist" - and it is also its limit: the stem has to stay long enough
 * not to match everything. This is a heuristic, not a morphological analyser,
 * and it errs towards finding the topic rather than missing it.
 */
final readonly class TopicMatcher
{
    private const MINIMUM_STEM_LENGTH = 4;

    /**
     * @var array<string, list<string>>
     */
    private const STOP_WORDS = [
        'de' => [
            'der', 'die', 'das', 'den', 'dem', 'des', 'ein', 'eine', 'einer', 'eines', 'einem', 'einen',
            'und', 'oder', 'an', 'am', 'in', 'im', 'zu', 'zum', 'zur', 'für', 'fur', 'mit', 'von', 'vom',
            'bei', 'auf', 'aus', 'nach', 'über', 'uber', 'als', 'wie',
        ],
        'en' => [
            'the', 'a', 'an', 'of', 'in', 'at', 'for', 'and', 'or', 'to', 'on', 'with', 'by', 'from', 'as',
        ],
    ];

    /**
     * Longest first, so "-ungen" is stripped before "-en".
     *
     * @var array<string, list<string>>
     */
    private const ENDINGS = [
        'de' => ['ungen', 'en', 'er', 'es', 'e', 'n', 's'],
        'en' => ['ing', 'es', 'ed', 's'],
    ];

    public function matches(string $topic, string $text, string $languageTag): bool
    {
        $stems = $this->significantStems($topic, $languageTag);
        if ($stems === []) {
            return false;
        }

        $tokens = $this->tokenize($text);
        if ($tokens === []) {
            return false;
        }

        foreach ($stems as $stem) {
            $found = false;
            foreach ($tokens as $token) {
                if (str_starts_with($token, $stem)) {
                    $found = true;
                    break;
                }
            }

            if (!$found) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return list<string>
     */
    public function significantStems(string $topic, string $languageTag): array
    {
        $language = $this->resolveLanguage($languageTag);
        $stopWords = self::STOP_WORDS[$language] ?? [];

        $stems = [];
        foreach ($this->tokenize($topic) as $word) {
            if (mb_strlen($word) < 3 || in_array($word, $stopWords, true)) {
                continue;
            }

            $stems[] = $this->stem($word, $language);
        }

        return array_values(array_unique($stems));
    }

    private function stem(string $word, string $language): string
    {
        foreach (self::ENDINGS[$language] ?? [] as $ending) {
            if (str_ends_with($word, $ending)
                && mb_strlen($word) - mb_strlen($ending) >= self::MINIMUM_STEM_LENGTH
            ) {
                return mb_substr($word, 0, mb_strlen($word) - mb_strlen($ending));
            }
        }

        return $word;
    }

    /**
     * @return list<string>
     */
    private function tokenize(string $text): array
    {
        $normalised = strtr(mb_strtolower($text), ['ä' => 'a', 'ö' => 'o', 'ü' => 'u', 'ß' => 'ss']);

        return preg_split('/[^\p{L}\p{N}]+/u', $normalised, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    private function resolveLanguage(string $languageTag): string
    {
        $primary = strtolower(explode('-', trim($languageTag))[0]);

        return $primary === '' ? 'de' : $primary;
    }
}
