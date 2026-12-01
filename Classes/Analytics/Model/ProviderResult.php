<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analytics\Model;

use Ahobitt\PageQuality\Enum\ProviderStatus;

/**
 * What one provider returned for one period, for all requested pages at once.
 *
 * Metrics are keyed by the normalised address of the requested page. A page
 * missing from a successful result had no data; a failed result says nothing
 * about any page.
 */
final readonly class ProviderResult
{
    /**
     * @param array<string, array<string, int|float>> $metricsByUrl
     * @param array<string, list<array<string, mixed>>> $extraByUrl
     */
    private function __construct(
        public ProviderStatus $status,
        public array $metricsByUrl,
        public string $error,
        public array $extraByUrl,
        /**
         * False when the service stopped before returning every row. Pages
         * missing from an incomplete answer are "not returned", not "no data".
         */
        public bool $complete = true,
    ) {}

    /**
     * @param array<string, array<string, int|float>> $metricsByUrl
     * @param array<string, list<array<string, mixed>>> $extraByUrl
     */
    public static function success(array $metricsByUrl, array $extraByUrl = [], bool $complete = true): self
    {
        return new self(ProviderStatus::Ok, $metricsByUrl, '', $extraByUrl, $complete);
    }

    public static function failure(string $error): self
    {
        return new self(ProviderStatus::Error, [], $error, []);
    }

    public function isSuccessful(): bool
    {
        return $this->status === ProviderStatus::Ok;
    }
}
