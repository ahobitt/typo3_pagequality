<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analytics\Model;

/**
 * An editorial hint derived from the metrics: a pointer to look at something,
 * never a verdict on the page.
 */
final readonly class Insight
{
    /**
     * @param list<string> $arguments
     */
    public function __construct(
        public string $identifier,
        public array $arguments = [],
    ) {}
}
