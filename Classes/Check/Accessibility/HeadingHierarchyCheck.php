<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Check\Accessibility;

use Ahobitt\PageQuality\Check\CheckInterface;
use Ahobitt\PageQuality\Enum\Dimension;
use Ahobitt\PageQuality\Enum\Severity;
use Ahobitt\PageQuality\Model\AnalysisContext;
use Ahobitt\PageQuality\Model\CheckResult;

/**
 * Screen reader users navigate a page by its heading outline. A skipped level
 * breaks that outline, which is why WCAG 1.3.1 treats headings as structure,
 * not as styling. Editors usually cause this by picking a heading for its size.
 */
final readonly class HeadingHierarchyCheck implements CheckInterface
{
    public function getIdentifier(): string
    {
        return 'a11y.headingHierarchy';
    }

    public function getDimension(): Dimension
    {
        return Dimension::Accessibility;
    }

    public function run(AnalysisContext $context): CheckResult
    {
        $headings = $context->document->getHeadings();

        if ($headings === []) {
            return $this->result(Severity::Problem, 'noHeadings');
        }

        $previousLevel = 0;
        foreach ($headings as $heading) {
            if ($previousLevel > 0 && $heading['level'] > $previousLevel + 1) {
                return $this->result(Severity::Problem, 'skipped', [
                    'h' . $previousLevel,
                    'h' . $heading['level'],
                    $heading['text'],
                ]);
            }
            $previousLevel = $heading['level'];
        }

        return $this->result(Severity::Ok, 'ok', [(string)count($headings)]);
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
            weight: 3,
        );
    }
}
