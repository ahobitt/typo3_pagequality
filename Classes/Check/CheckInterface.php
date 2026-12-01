<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Check;

use Ahobitt\PageQuality\Enum\Dimension;
use Ahobitt\PageQuality\Model\AnalysisContext;
use Ahobitt\PageQuality\Model\CheckResult;

/**
 * A single rule a page is measured against.
 *
 * Implementations are collected automatically through the service tag
 * "ue_pagequality.check" (see Configuration/Services.yaml). Adding a rule means
 * adding one class - no registry, no configuration.
 *
 * A check must never throw for content reasons. If it cannot evaluate a page,
 * it returns Severity::NotApplicable so the score is not distorted.
 */
interface CheckInterface
{
    /**
     * Stable identifier, also used as the translation key prefix.
     *
     * @return non-empty-string
     */
    public function getIdentifier(): string;

    public function getDimension(): Dimension;

    public function run(AnalysisContext $context): CheckResult;
}
