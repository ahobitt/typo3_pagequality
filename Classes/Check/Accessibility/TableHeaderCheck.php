<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Check\Accessibility;

use Ahobitt\PageQuality\Check\CheckInterface;
use Ahobitt\PageQuality\Enum\Dimension;
use Ahobitt\PageQuality\Enum\Severity;
use Ahobitt\PageQuality\Model\AnalysisContext;
use Ahobitt\PageQuality\Model\CheckResult;

/**
 * A data table without header cells cannot be read row by row with assistive
 * technology (WCAG 1.3.1). Course schedules and office hours are the usual
 * offenders.
 */
final readonly class TableHeaderCheck implements CheckInterface
{
    public function getIdentifier(): string
    {
        return 'a11y.tableHeader';
    }

    public function getDimension(): Dimension
    {
        return Dimension::Accessibility;
    }

    public function run(AnalysisContext $context): CheckResult
    {
        $main = $context->document->getMainElement();
        if ($main === null) {
            return $this->result(Severity::NotApplicable, 'notApplicable');
        }

        $tables = $context->document->query('.//table', $main);
        if ($tables === []) {
            return $this->result(Severity::NotApplicable, 'notApplicable');
        }

        $withoutHeader = 0;
        foreach ($tables as $table) {
            if ($context->document->query('.//th', $table) === []) {
                ++$withoutHeader;
            }
        }

        if ($withoutHeader > 0) {
            return $this->result(Severity::Problem, 'missing', [(string)$withoutHeader, (string)count($tables)]);
        }

        return $this->result(Severity::Ok, 'ok', [(string)count($tables)]);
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
