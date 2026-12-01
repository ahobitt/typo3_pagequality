<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analytics\Model;

/**
 * A span of whole days, both ends included.
 */
final readonly class Period
{
    public function __construct(
        public \DateTimeImmutable $start,
        public \DateTimeImmutable $end,
    ) {}

    /**
     * The span of the same length directly before this one - what a trend is
     * measured against.
     */
    public function previous(): self
    {
        $end = $this->start->modify('-1 day');

        return new self($end->modify(sprintf('-%d days', $this->getDays() - 1)), $end);
    }

    public function getDays(): int
    {
        return (int)$this->start->diff($this->end)->days + 1;
    }

    public function getStart(): string
    {
        return $this->start->format('Y-m-d');
    }

    public function getEnd(): string
    {
        return $this->end->format('Y-m-d');
    }
}
