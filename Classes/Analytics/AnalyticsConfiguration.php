<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analytics;

use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;

/**
 * Typed access to the analytics settings.
 *
 * Secrets never come from here: the Matomo token is read from the environment
 * only, so it is not stored in the database, not shown in the backend and not
 * exported with the extension configuration.
 */
final readonly class AnalyticsConfiguration
{
    public const MATOMO_TOKEN_VARIABLE = 'UE_PAGEQUALITY_MATOMO_TOKEN';

    /**
     * Path to the service account key file - a path, not the key itself. A
     * multi-line private key in an environment variable is fragile, and
     * environment variables show up in debug output.
     */
    public const SEARCH_CONSOLE_CREDENTIALS_VARIABLE = 'UE_PAGEQUALITY_GSC_CREDENTIALS_FILE';

    private const DEFAULT_PERIOD_DAYS = 28;
    private const DEFAULT_LAG_DAYS = 3;
    private const DEFAULT_TIMEOUT = 30;
    /**
     * Search terms are opt-in: they are texts people typed, and on staff
     * pages they can contain names. Privacy by default.
     */
    private const DEFAULT_MAX_QUERIES = 0;

    private const DEFAULT_RETENTION_DAYS = 365;

    public function __construct(private ExtensionConfiguration $extensionConfiguration) {}

    public function isEnabled(): bool
    {
        return (bool)$this->get('analytics/enabled');
    }

    public function getPeriodDays(): int
    {
        return $this->positiveInt('analytics/periodDays', self::DEFAULT_PERIOD_DAYS);
    }

    /**
     * Days between today and the end of the period. Search Console publishes
     * its numbers two to three days late; ending the period yesterday would
     * make its last days systematically too low and skew every trend.
     */
    public function getLagDays(): int
    {
        $value = $this->get('analytics/lagDays');

        return is_numeric($value) && (int)$value >= 1 ? (int)$value : self::DEFAULT_LAG_DAYS;
    }

    /**
     * Switched on in the configuration. Whether it is also usable - token set,
     * URL reachable - the provider reports as an error, so that "switched off"
     * and "misconfigured" never look the same.
     */
    /**
     * Days of history to keep; 0 keeps everything.
     */
    public function getRetentionDays(): int
    {
        $value = $this->get('analytics/retentionDays');

        return is_numeric($value) && (int)$value >= 0 ? (int)$value : self::DEFAULT_RETENTION_DAYS;
    }

    public function isMatomoEnabled(): bool
    {
        return $this->isEnabled() && (bool)$this->get('analytics/matomo/enabled');
    }

    public function getMatomoBaseUrl(): string
    {
        return rtrim(trim((string)$this->get('analytics/matomo/baseUrl')), '/');
    }

    public function getMatomoSiteId(): int
    {
        return $this->positiveInt('analytics/matomo/siteId', 0);
    }

    public function getMatomoTimeout(): int
    {
        return $this->positiveInt('analytics/matomo/requestTimeout', self::DEFAULT_TIMEOUT);
    }

    public function getMatomoToken(): string
    {
        $token = getenv(self::MATOMO_TOKEN_VARIABLE);

        return is_string($token) ? trim($token) : '';
    }

    public function isSearchConsoleEnabled(): bool
    {
        return $this->isEnabled() && (bool)$this->get('analytics/searchConsole/enabled');
    }

    public function getSearchConsoleProperty(): string
    {
        return trim((string)$this->get('analytics/searchConsole/property'));
    }

    public function getSearchConsoleTimeout(): int
    {
        return $this->positiveInt('analytics/searchConsole/requestTimeout', self::DEFAULT_TIMEOUT);
    }

    public function getSearchConsoleCredentialsFile(): string
    {
        $path = getenv(self::SEARCH_CONSOLE_CREDENTIALS_VARIABLE);

        return is_string($path) ? trim($path) : '';
    }

    /**
     * 0 switches the query lists off entirely - for sites whose data
     * protection officer prefers not to store search terms at all.
     */
    public function getSearchConsoleMaxQueries(): int
    {
        $value = $this->get('analytics/searchConsole/maxQueries');

        return is_numeric($value) && (int)$value >= 0 ? (int)$value : self::DEFAULT_MAX_QUERIES;
    }

    private function positiveInt(string $path, int $default): int
    {
        $value = $this->get($path);

        return is_numeric($value) && (int)$value > 0 ? (int)$value : $default;
    }

    private function get(string $path): mixed
    {
        try {
            return $this->extensionConfiguration->get('ue_pagequality', $path);
        } catch (\Throwable) {
            return null;
        }
    }
}
