<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analytics;

use Ahobitt\PageQuality\Analytics\Model\PageMetrics;
use Ahobitt\PageQuality\Enum\ProviderStatus;

/**
 * Whether a page's figures for a period need fetching again.
 *
 * Measured against the providers a run would actually ask, not against
 * whatever happens to be stored. An earlier version asked "is anything stored
 * and nothing failed?" - so after a run for Matomo alone, a later run for
 * Search Console found a row, saw no failure, and skipped every page. The
 * same happened to a provider switched on after the row was written.
 */
final readonly class CompletenessPolicy
{
    /**
     * Outcomes that asking again would not change. "Not returned" belongs
     * here: it comes from the size of the property, which is the same tomorrow.
     */
    private const FINAL_STATUSES = [ProviderStatus::Ok, ProviderStatus::NoData, ProviderStatus::NotReturned];

    /**
     * @param list<string> $expectedProviders Requested and currently switched on
     */
    public function isComplete(?PageMetrics $existing, array $expectedProviders): bool
    {
        if ($expectedProviders === []) {
            return true;
        }

        if ($existing === null) {
            return false;
        }

        foreach ($expectedProviders as $identifier) {
            $metrics = $existing->get($identifier);

            // Never fetched for this period, failed, or stored while switched off.
            if ($metrics === null || !in_array($metrics->status, self::FINAL_STATUSES, true)) {
                return false;
            }
        }

        return true;
    }
}
