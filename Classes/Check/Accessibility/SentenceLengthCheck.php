<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Check\Accessibility;

use Ahobitt\PageQuality\Analysis\ReadabilityAnalyzer;
use Ahobitt\PageQuality\Check\CheckInterface;
use Ahobitt\PageQuality\Enum\Dimension;
use Ahobitt\PageQuality\Enum\Severity;
use Ahobitt\PageQuality\Model\AnalysisContext;
use Ahobitt\PageQuality\Model\CheckResult;

/**
 * The actionable half of the readability analysis.
 *
 * A score tells an editor that something is wrong; a quoted sentence tells them
 * what to shorten. Sentence length is also the one lever that reliably moves
 * German administrative prose in the right direction.
 */
final readonly class SentenceLengthCheck implements CheckInterface
{
    private const COMFORTABLE = 16.0;
    private const ACCEPTABLE = 20.0;

    public function __construct(private ReadabilityAnalyzer $analyzer) {}

    public function getIdentifier(): string
    {
        return 'a11y.sentenceLength';
    }

    public function getDimension(): Dimension
    {
        return Dimension::Accessibility;
    }

    public function run(AnalysisContext $context): CheckResult
    {
        if (!$this->analyzer->supportsLanguage($context->expectedLanguageTag)) {
            return $this->result(Severity::NotApplicable, 'unsupportedLanguage', [$context->expectedLanguageTag]);
        }

        $result = $this->analyzer->analyseBlocks($context->document->getProseBlocks(), $context->expectedLanguageTag);

        if ($result->isTooShortToJudge()) {
            return $this->result(Severity::NotApplicable, 'tooShort');
        }

        $average = round($result->averageSentenceLength, 1);
        $longSentenceCount = count($result->longSentences);

        if ($result->averageSentenceLength > self::ACCEPTABLE) {
            return $this->result(Severity::Problem, 'tooLong', [
                (string)$average,
                (string)$result->longestSentenceWordCount,
                $result->getExcerptOfLongestSentence(),
            ]);
        }

        if ($longSentenceCount > 0) {
            return $this->result(Severity::Notice, 'someLong', [
                (string)$longSentenceCount,
                (string)$result->longestSentenceWordCount,
                $result->getExcerptOfLongestSentence(),
            ]);
        }

        if ($result->averageSentenceLength > self::COMFORTABLE) {
            return $this->result(Severity::Notice, 'borderline', [(string)$average]);
        }

        return $this->result(Severity::Ok, 'ok', [(string)$average]);
    }

    /**
     * @param list<string> $arguments
     */
    private function result(Severity $severity, string $state, array $arguments = []): CheckResult
    {
        return CheckResult::create(
            $this->getIdentifier(),
            $this->getDimension(),
            $severity,
            'check.' . $this->getIdentifier() . '.' . $state,
            $arguments,
            weight: 2,
        );
    }
}
