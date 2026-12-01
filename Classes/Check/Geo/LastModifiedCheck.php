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
 * A machine-readable date of last change. Answer engines weigh recency heavily,
 * and for deadline-driven university content readers need it just as much.
 */
final readonly class LastModifiedCheck implements CheckInterface
{
    public function __construct(private JsonLdWalker $walker) {}

    public function getIdentifier(): string
    {
        return 'geo.lastModified';
    }

    public function getDimension(): Dimension
    {
        return Dimension::Geo;
    }

    public function run(AnalysisContext $context): CheckResult
    {
        if ($this->hasStructuredDate($context) || $this->hasMarkupDate($context)) {
            return $this->result(Severity::Ok, 'ok');
        }

        return $this->result(Severity::Notice, 'missing');
    }

    private function hasStructuredDate(AnalysisContext $context): bool
    {
        // Recursive: in an @graph the date sits on a nested node, not on the
        // block itself.
        return $this->walker->hasAnyProperty(
            $context->document->getJsonLdBlocks(),
            ['dateModified', 'datePublished'],
        );
    }

    private function hasMarkupDate(AnalysisContext $context): bool
    {
        if ($context->document->getMetaContent('date') !== '') {
            return true;
        }

        return $context->document->queryFirst('//time[@datetime]') !== null;
    }

    private function result(Severity $severity, string $state): CheckResult
    {
        return CheckResult::create(
            $this->getIdentifier(),
            $this->getDimension(),
            $severity,
            'check.' . $this->getIdentifier() . '.' . $state,
            weight: 1,
        );
    }
}
