<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Check\Geo;

use Ahobitt\PageQuality\Analysis\GermanDateExtractor;
use Ahobitt\PageQuality\Analysis\StructuredDateCollector;
use Ahobitt\PageQuality\Check\CheckInterface;
use Ahobitt\PageQuality\Enum\Dimension;
use Ahobitt\PageQuality\Enum\Severity;
use Ahobitt\PageQuality\Model\AnalysisContext;
use Ahobitt\PageQuality\Model\CheckResult;
use Ahobitt\PageQuality\Model\StructuredDateClaim;

/**
 * Compares the dates a page asserts in its structured data with the dates a
 * reader can see.
 *
 * A wrong machine readable deadline is worse than a missing one: an answer
 * engine will state it confidently, and nobody proof-reads JSON-LD.
 *
 * The comparison is asymmetric on purpose. Every structured date must be backed
 * by the visible text, but the text may mention as many further dates as it
 * likes - exam dates, semester start, office hours - without all of them
 * needing markup.
 */
final readonly class StructuredDataConsistencyCheck implements CheckInterface
{
    public function __construct(
        private StructuredDateCollector $dateCollector,
        private GermanDateExtractor $dateExtractor,
    ) {}

    public function getIdentifier(): string
    {
        return 'geo.structuredDataConsistency';
    }

    public function getDimension(): Dimension
    {
        return Dimension::Geo;
    }

    public function run(AnalysisContext $context): CheckResult
    {
        // The date extractor only reads German notation; on other languages a
        // correct page would be reported as contradicting itself.
        if (!$this->dateExtractor->supportsLanguage($context->expectedLanguageTag)) {
            return $this->result(Severity::NotApplicable, 'unsupportedLanguage', [$context->expectedLanguageTag]);
        }

        $claims = $this->dateCollector->collect($context->document->getJsonLdBlocks());

        if ($claims === []) {
            return $this->result(Severity::NotApplicable, 'notApplicable');
        }

        $mentions = $this->dateExtractor->extract($context->document->getVisibleTextContent());

        $unbacked = array_values(array_filter(
            $claims,
            static fn(StructuredDateClaim $claim): bool => !$mentions->contains($claim->isoDate),
        ));

        if ($unbacked === []) {
            return $this->result(Severity::Ok, 'ok', [(string)count($claims)]);
        }

        $unbackedList = implode(', ', array_map(
            static fn(StructuredDateClaim $claim): string => $claim->format(),
            array_slice($unbacked, 0, 4),
        ));

        // A page that shows no date at all probably just does not print it,
        // which is a different - and milder - defect than a page that shows a
        // date contradicting its own markup.
        if ($mentions->isEmpty()) {
            return $this->result(Severity::Notice, 'notVisible', [$unbackedList]);
        }

        return $this->result(Severity::Problem, 'contradiction', [
            $unbackedList,
            implode(', ', $mentions->format()),
        ]);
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
