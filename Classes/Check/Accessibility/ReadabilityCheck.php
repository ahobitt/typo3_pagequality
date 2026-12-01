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
 * Comprehensibility, filed under accessibility rather than under SEO.
 *
 * For a public body this is not a ranking question: BITV 2.0 requires content
 * to be understandable, and a text nobody can follow excludes people just as
 * effectively as a missing alt text.
 */
final readonly class ReadabilityCheck implements CheckInterface
{
    private const EASY_ENOUGH = 50;
    private const HARD = 30;

    public function __construct(private ReadabilityAnalyzer $analyzer) {}

    public function getIdentifier(): string
    {
        return 'a11y.readability';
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

        if ($result->score >= self::EASY_ENOUGH) {
            return $this->result(Severity::Ok, 'ok', [(string)$result->score]);
        }

        if ($result->score >= self::HARD) {
            return $this->result(Severity::Notice, 'demanding', [(string)$result->score]);
        }

        return $this->result(Severity::Problem, 'hard', [(string)$result->score]);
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
