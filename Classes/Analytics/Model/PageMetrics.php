<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analytics\Model;

/**
 * Everything the analytics services know about one page version in one period.
 *
 * Deliberately separate from the quality report. These numbers say whether a
 * page is used and found, not how good it is, and they never feed into the
 * quality scores.
 */
final readonly class PageMetrics
{
    /**
     * @param array<string, ProviderMetrics> $providers Keyed by provider identifier
     */
    public function __construct(
        public int $pageUid,
        public int $languageId,
        public string $url,
        public Period $period,
        public array $providers,
        public int $fetchedAt,
        public bool $canonicalPointsElsewhere = false,
    ) {}

    public function get(string $providerIdentifier): ?ProviderMetrics
    {
        return $this->providers[$providerIdentifier] ?? null;
    }
}
