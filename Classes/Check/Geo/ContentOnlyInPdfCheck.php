<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Check\Geo;

use Ahobitt\PageQuality\Check\CheckInterface;
use Ahobitt\PageQuality\Enum\Dimension;
use Ahobitt\PageQuality\Enum\Severity;
use Ahobitt\PageQuality\Model\AnalysisContext;
use Ahobitt\PageQuality\Model\CheckResult;

/**
 * The classic university failure mode: a page that consists of a headline and a
 * link to a PDF. Neither crawlers nor screen readers get at that content, and
 * an untagged PDF fails accessibility requirements outright. This check is
 * filed under GEO but flags an accessibility problem just as much.
 */
final readonly class ContentOnlyInPdfCheck implements CheckInterface
{
    private const MINIMUM_TEXT_LENGTH = 600;
    private const MANY_DOCUMENTS = 3;

    public function getIdentifier(): string
    {
        return 'geo.contentOnlyInPdf';
    }

    public function getDimension(): Dimension
    {
        return Dimension::Geo;
    }

    public function run(AnalysisContext $context): CheckResult
    {
        $documentLinks = 0;
        foreach ($context->document->getContentLinks() as $link) {
            $href = mb_strtolower($link->getAttribute('href'));
            if (str_contains($href, '.pdf')) {
                ++$documentLinks;
            }
        }

        if ($documentLinks === 0) {
            return $this->result(Severity::NotApplicable, 'notApplicable');
        }

        $textLength = mb_strlen($context->document->getMainTextContent());

        if ($textLength < self::MINIMUM_TEXT_LENGTH) {
            return $this->result(Severity::Problem, 'offloaded', [(string)$documentLinks, (string)$textLength]);
        }

        if ($documentLinks >= self::MANY_DOCUMENTS) {
            return $this->result(Severity::Notice, 'many', [(string)$documentLinks]);
        }

        return $this->result(Severity::Ok, 'ok', [(string)$documentLinks]);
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
