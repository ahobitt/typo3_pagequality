<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Enum;

/**
 * The three quality dimensions a page is rated in. They are deliberately equal
 * in rank: a page that ranks well but cannot be used with a screen reader is
 * not a good page.
 */
enum Dimension: string
{
    case Seo = 'seo';
    case Geo = 'geo';
    case Accessibility = 'accessibility';

    public function getLabelKey(): string
    {
        return 'LLL:EXT:ue_pagequality/Resources/Private/Language/locallang.xlf:dimension.' . $this->value;
    }

    public function getDatabaseColumn(): string
    {
        return 'score_' . $this->value;
    }
}
