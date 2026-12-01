<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analytics\Model;

use Ahobitt\PageQuality\Enum\ProviderStatus;

/**
 * One provider's numbers for one page.
 */
final readonly class ProviderMetrics
{
    /**
     * @param array<string, int|float> $current
     * @param array<string, int|float> $previous
     * @param list<array<string, mixed>> $extra For example the top search queries
     */
    public function __construct(
        public ProviderStatus $status,
        public array $current = [],
        public array $previous = [],
        /**
         * Whether the previous period could be fetched at all. "Previously
         * zero" and "previously unknown" must not be confused: the first is a
         * new page, the second means no trend can be shown.
         */
        public bool $hasPrevious = false,
        public string $error = '',
        public array $extra = [],
        /**
         * When this provider's figures were fetched. Kept per provider: a run
         * for Matomo alone must not make week-old Search Console figures look
         * fresh.
         */
        public int $fetchedAt = 0,
    ) {}

    public static function disabled(): self
    {
        return new self(ProviderStatus::Disabled);
    }

    public static function failed(string $error): self
    {
        return new self(ProviderStatus::Error, error: $error);
    }

    public function value(string $key): int|float
    {
        return $this->current[$key] ?? 0;
    }

    public function previousValue(string $key): int|float
    {
        return $this->previous[$key] ?? 0;
    }
}
