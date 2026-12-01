<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analysis;

use Ahobitt\PageQuality\Model\StructuredDateClaim;

/**
 * Collects the dates a page asserts in its JSON-LD.
 *
 * Only content bearing properties are collected. Publication metadata such as
 * dateModified is left out on purpose: it is rarely printed on the page, so
 * requiring it to be visible would flag correct pages.
 */
final readonly class StructuredDateCollector
{
    /**
     * @var list<string>
     */
    private const CONTENT_DATE_PROPERTIES = [
        'startDate',
        'endDate',
        'applicationStartDate',
        'applicationDeadline',
        'validFrom',
        'validThrough',
        'previousStartDate',
        'doorTime',
        'availabilityStarts',
        'availabilityEnds',
    ];

    public function __construct(private JsonLdWalker $walker) {}

    /**
     * @param list<array<string, mixed>> $blocks
     * @return list<StructuredDateClaim>
     */
    public function collect(array $blocks): array
    {
        $claims = [];

        foreach ($this->walker->collectProperties($blocks, self::CONTENT_DATE_PROPERTIES) as $property) {
            $isoDate = $this->normaliseDate($property['value']);
            if ($isoDate !== null) {
                $claims[] = new StructuredDateClaim($property['property'], $isoDate, $property['type']);
            }
        }

        return $this->deduplicate($claims);
    }

    /**
     * Accepts "2026-10-15" as well as full ISO 8601 timestamps.
     */
    private function normaliseDate(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', trim($value), $matches) !== 1) {
            return null;
        }

        $month = (int)$matches[2];
        $day = (int)$matches[3];

        if ($month < 1 || $month > 12 || $day < 1 || $day > 31) {
            return null;
        }

        return sprintf('%s-%02d-%02d', $matches[1], $month, $day);
    }

    /**
     * @param list<StructuredDateClaim> $claims
     * @return list<StructuredDateClaim>
     */
    private function deduplicate(array $claims): array
    {
        $seen = [];
        $unique = [];

        foreach ($claims as $claim) {
            $key = $claim->schemaType . '|' . $claim->property . '|' . $claim->isoDate;
            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $unique[] = $claim;
        }

        return $unique;
    }
}
