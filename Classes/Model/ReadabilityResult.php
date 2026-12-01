<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Model;

final readonly class ReadabilityResult
{
    /**
     * @param list<string> $longSentences
     */
    public function __construct(
        public int $sentenceCount,
        public int $wordCount,
        public float $averageSentenceLength,
        public float $averageSyllablesPerWord,
        public int $score,
        public array $longSentences,
        public string $longestSentence,
        public int $longestSentenceWordCount,
    ) {}

    /**
     * Too little running text to say anything meaningful - navigation pages,
     * link lists, contact stubs.
     */
    public function isTooShortToJudge(): bool
    {
        return $this->wordCount < 100 || $this->sentenceCount < 3;
    }

    public function getExcerptOfLongestSentence(int $length = 80): string
    {
        return mb_strlen($this->longestSentence) <= $length
            ? $this->longestSentence
            : mb_substr($this->longestSentence, 0, $length) . '…';
    }
}
