<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Check\Geo;

use Ahobitt\PageQuality\Analysis\JsonLdWalker;
use Ahobitt\PageQuality\Check\CheckInterface;
use Ahobitt\PageQuality\Enum\Dimension;
use Ahobitt\PageQuality\Enum\Severity;
use Ahobitt\PageQuality\Model\AnalysisContext;
use Ahobitt\PageQuality\Model\CheckResult;

/**
 * Structured data is how a machine learns what kind of thing a page describes.
 * For a university the relevant types are Course, Event, Person and
 * EducationalOrganization - without them a degree programme page is just text.
 */
final readonly class StructuredDataCheck implements CheckInterface
{
    public function __construct(private JsonLdWalker $walker) {}

    public function getIdentifier(): string
    {
        return 'geo.structuredData';
    }

    public function getDimension(): Dimension
    {
        return Dimension::Geo;
    }

    public function run(AnalysisContext $context): CheckResult
    {
        $scriptCount = $context->document->countJsonLdScripts();
        $blocks = $context->document->getJsonLdBlocks();

        if ($scriptCount === 0) {
            return $this->result(Severity::Problem, 'missing');
        }

        if (count($blocks) < $scriptCount) {
            return $this->result(Severity::Problem, 'invalid');
        }

        // Recursive, so an @graph wrapper or a nested CourseInstance counts.
        $types = $this->walker->collectTypes($blocks);
        if ($types === []) {
            return $this->result(Severity::Notice, 'untyped');
        }

        return $this->result(Severity::Ok, 'ok', [implode(', ', $types)]);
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
