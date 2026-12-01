<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Check\Accessibility;

use Ahobitt\PageQuality\Check\CheckInterface;
use Ahobitt\PageQuality\Enum\Dimension;
use Ahobitt\PageQuality\Enum\Severity;
use Ahobitt\PageQuality\Model\AnalysisContext;
use Ahobitt\PageQuality\Model\CheckResult;

/**
 * Embedded frames - lecture recordings, maps, external booking tools - need a
 * title so that assistive technology can announce what they contain
 * (WCAG 4.1.2).
 */
final readonly class FrameTitleCheck implements CheckInterface
{
    public function getIdentifier(): string
    {
        return 'a11y.frameTitle';
    }

    public function getDimension(): Dimension
    {
        return Dimension::Accessibility;
    }

    public function run(AnalysisContext $context): CheckResult
    {
        $frames = $context->document->query('//body//iframe');

        if ($frames === []) {
            return $this->result(Severity::NotApplicable, 'notApplicable');
        }

        $untitled = 0;
        foreach ($frames as $frame) {
            if (trim($frame->getAttribute('title')) === '') {
                ++$untitled;
            }
        }

        if ($untitled > 0) {
            return $this->result(Severity::Problem, 'missing', [(string)$untitled]);
        }

        return $this->result(Severity::Ok, 'ok', [(string)count($frames)]);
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
            weight: 1,
        );
    }
}
