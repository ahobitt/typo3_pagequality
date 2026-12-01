<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analytics;

use Ahobitt\PageQuality\Analytics\Model\MetricsUrls;
use Ahobitt\PageQuality\Analytics\Model\Period;
use Ahobitt\PageQuality\Analytics\Model\ProviderResult;

/**
 * A source of page metrics.
 *
 * Collected automatically through the service tag
 * "ue_pagequality.analytics_provider". The seam is honest for fetching, not
 * yet for storing and showing: a further source such as Plausible needs this
 * class, plus columns in ext_tables.sql, a column map in PageMetricsRepository
 * and an entry in MetricsPresenter's order. Fine for two providers; a generic
 * per-provider child table would be the step for more.
 *
 * A provider is asked about many pages at once. Both Matomo and Search Console
 * can return a whole site in a single request, and asking page by page would
 * cost thousands of requests and run into quotas.
 */
interface AnalyticsProviderInterface
{
    /**
     * @return non-empty-string
     */
    public function getIdentifier(): string;

    public function isEnabled(): bool;

    /**
     * The address this source knows a page under.
     */
    public function selectUrl(MetricsUrls $urls): string;

    /**
     * Must not throw for service problems: those come back as a failed
     * result, so one broken source never takes the others down.
     *
     * @param list<string> $urls
     * @param bool $includeDetails Also fetch per page details such as the top
     *                             search queries. Only asked for the current
     *                             period: repeating them for the comparison
     *                             period would cost quota for nothing shown.
     */
    public function fetch(array $urls, Period $period, bool $includeDetails = false): ProviderResult;
}
