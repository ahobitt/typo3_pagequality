<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Check\Seo;

use Ahobitt\PageQuality\Check\CheckInterface;
use Ahobitt\PageQuality\Enum\Dimension;
use Ahobitt\PageQuality\Enum\Severity;
use Ahobitt\PageQuality\Model\AnalysisContext;
use Ahobitt\PageQuality\Model\CheckResult;
use Ahobitt\PageQuality\Model\EditTarget;

/**
 * A canonical link that points somewhere else removes the page from the index.
 * On a university site this usually happens by accident when pages are copied.
 */
final readonly class CanonicalLinkCheck implements CheckInterface
{
    public function getIdentifier(): string
    {
        return 'seo.canonical';
    }

    public function getDimension(): Dimension
    {
        return Dimension::Seo;
    }

    public function run(AnalysisContext $context): CheckResult
    {
        $canonical = $context->document->getLinkHref('canonical');

        if ($canonical === '') {
            return $this->result($context, Severity::Notice, 'missing');
        }

        if ($this->normalise($canonical) !== $this->normalise($context->url)) {
            return $this->result($context, Severity::Problem, 'foreign', [$canonical]);
        }

        return $this->result($context, Severity::Ok, 'ok');
    }

    private function normalise(string $url): string
    {
        return rtrim(strtok($url, '?') ?: $url, '/');
    }

    /**
     * @param list<string> $arguments
     */
    private function result(AnalysisContext $context, Severity $severity, string $state, array $arguments = []): CheckResult
    {
        return CheckResult::create(
            $this->getIdentifier(),
            $this->getDimension(),
            $severity,
            'check.' . $this->getIdentifier() . '.' . $state,
            $arguments,
            $severity === Severity::Ok ? null : EditTarget::pageProperties($context->getEditablePageUid(), 'canonical_link'),
            weight: 2,
        );
    }
}
