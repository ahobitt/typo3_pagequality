<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analytics\Model;

/**
 * How numbers and dates are written for the current backend user.
 *
 * Passed in rather than looked up, so the presenter stays free of TYPO3 and
 * can be tested directly.
 */
final readonly class DisplayFormat
{
    public function __construct(
        public string $decimalSeparator = ',',
        public string $thousandsSeparator = '.',
        public string $dateFormat = 'd.m.Y',
    ) {}
}
