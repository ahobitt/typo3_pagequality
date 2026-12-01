<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analysis\Readability;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * The language dependent part of the readability analysis.
 *
 * Sentence splitting, word counting and long sentence detection are the same
 * everywhere; abbreviations, syllable rules and the score formula are not.
 * Adding a language means adding one class.
 */
#[AutoconfigureTag('ue_pagequality.readability_profile')]
interface ReadabilityProfileInterface
{
    public function supportsLanguage(string $languageTag): bool;

    /**
     * Abbreviations whose full stop does not end a sentence.
     *
     * @return list<string>
     */
    public function getAbbreviations(): array;

    public function countSyllables(string $word): int;

    /**
     * @return int Normalised 0-100, higher is easier to read
     */
    public function calculateScore(float $averageSentenceLength, float $averageSyllablesPerWord): int;
}
