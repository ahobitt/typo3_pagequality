<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Check\Seo;

use Ahobitt\PageQuality\Check\CheckInterface;
use Ahobitt\PageQuality\Enum\Dimension;
use Ahobitt\PageQuality\Enum\Severity;
use Ahobitt\PageQuality\Model\AnalysisContext;
use Ahobitt\PageQuality\Model\CheckResult;

/**
 * Exactly one first level heading per document. Relevant for search engines and
 * for screen reader users navigating by heading level alike.
 */
final readonly class SingleH1Check implements CheckInterface
{
    public function getIdentifier(): string
    {
        return 'seo.singleH1';
    }

    public function getDimension(): Dimension
    {
        return Dimension::Seo;
    }

    public function run(AnalysisContext $context): CheckResult
    {
        $count = count(array_filter(
            $context->document->getHeadings(),
            static fn(array $heading): bool => $heading['level'] === 1,
        ));

        $state = match (true) {
            $count === 1 => 'ok',
            $count === 0 => 'missing',
            default => 'multiple',
        };

        return CheckResult::create(
            $this->getIdentifier(),
            $this->getDimension(),
            $count === 1 ? Severity::Ok : Severity::Problem,
            'check.' . $this->getIdentifier() . '.' . $state,
            [(string)$count],
            weight: 2,
        );
    }
}
