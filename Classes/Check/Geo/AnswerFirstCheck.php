<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Check\Geo;

use Ahobitt\PageQuality\Check\CheckInterface;
use Ahobitt\PageQuality\Enum\Dimension;
use Ahobitt\PageQuality\Enum\Severity;
use Ahobitt\PageQuality\Model\AnalysisContext;
use Ahobitt\PageQuality\Model\CheckResult;

/**
 * Generative engines read a page in chunks and quote the passage that answers
 * the question. A page whose first paragraph answers its own headline is far
 * more likely to be quoted correctly - and easier to read for everyone else.
 */
final readonly class AnswerFirstCheck implements CheckInterface
{
    private const MIN_LENGTH = 40;
    private const MAX_LENGTH = 400;

    public function getIdentifier(): string
    {
        return 'geo.answerFirst';
    }

    public function getDimension(): Dimension
    {
        return Dimension::Geo;
    }

    public function run(AnalysisContext $context): CheckResult
    {
        $introduction = $context->document->getIntroductionText();
        $length = mb_strlen($introduction);

        if ($introduction === '') {
            return $this->result(Severity::Problem, 'missing');
        }

        if ($length < self::MIN_LENGTH) {
            return $this->result(Severity::Notice, 'tooShort', [(string)$length]);
        }

        if ($length > self::MAX_LENGTH) {
            return $this->result(Severity::Notice, 'tooLong', [(string)$length, (string)self::MAX_LENGTH]);
        }

        return $this->result(Severity::Ok, 'ok', [(string)$length]);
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
