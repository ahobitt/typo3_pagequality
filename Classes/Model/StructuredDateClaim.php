<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Model;

/**
 * One date a page asserts in machine readable form.
 */
final readonly class StructuredDateClaim
{
    public function __construct(
        public string $property,
        public string $isoDate,
        public string $schemaType = '',
    ) {}

    public function format(): string
    {
        $readable = implode('.', array_reverse(explode('-', $this->isoDate)));
        $label = $this->schemaType !== ''
            ? $this->schemaType . '.' . $this->property
            : $this->property;

        return $label . ' = ' . $readable;
    }
}
