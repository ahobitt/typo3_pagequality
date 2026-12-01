<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analytics\Matomo;

use Ahobitt\PageQuality\Analytics\AnalyticsConfiguration;
use Ahobitt\PageQuality\Analytics\AnalyticsProviderInterface;
use Ahobitt\PageQuality\Analytics\Model\MetricsUrls;
use Ahobitt\PageQuality\Analytics\Model\Period;
use Ahobitt\PageQuality\Analytics\Model\ProviderResult;
use Ahobitt\PageQuality\Exception\AnalyticsRequestFailedException;

/**
 * Page views, entries and time on page from Matomo.
 *
 * One request per period returns the whole site (Actions.getPageUrls, flat),
 * which is then matched against the requested pages. Asking per page would
 * mean thousands of requests for a university site.
 *
 * Only figures that do not depend on recognising individual visitors are
 * used. The university runs Matomo without cookies, so unique visitors and
 * returning visitors are heuristic at best and are deliberately left out.
 */
final readonly class MatomoProvider implements AnalyticsProviderInterface
{
    public const IDENTIFIER = 'matomo';

    public function __construct(
        private MatomoClient $client,
        private AnalyticsConfiguration $configuration,
        private MatomoReportParser $parser,
    ) {}

    public function getIdentifier(): string
    {
        return self::IDENTIFIER;
    }

    public function isEnabled(): bool
    {
        return $this->configuration->isMatomoEnabled();
    }

    /**
     * Matomo counts the address that was actually opened.
     */
    public function selectUrl(MetricsUrls $urls): string
    {
        return $urls->visitedUrl;
    }

    public function fetch(array $urls, Period $period, bool $includeDetails = false): ProviderResult
    {
        $problem = $this->configurationProblem();
        if ($problem !== null) {
            return ProviderResult::failure($problem);
        }

        try {
            $rows = $this->client->call('Actions.getPageUrls', [
                'idSite' => $this->configuration->getMatomoSiteId(),
                'period' => 'range',
                'date' => $period->getStart() . ',' . $period->getEnd(),
                'flat' => 1,
                'filter_limit' => -1,
            ]);
        } catch (AnalyticsRequestFailedException $exception) {
            return ProviderResult::failure($exception->getMessage());
        }

        return ProviderResult::success($this->parser->parse($rows, $urls));
    }

    private function configurationProblem(): ?string
    {
        if ($this->configuration->getMatomoBaseUrl() === '') {
            return 'Matomo is enabled, but analytics.matomo.baseUrl is not set.';
        }

        if ($this->configuration->getMatomoSiteId() <= 0) {
            return 'Matomo is enabled, but analytics.matomo.siteId is not set.';
        }

        if ($this->configuration->getMatomoToken() === '') {
            return sprintf(
                'Matomo is enabled, but the environment variable %s is not set.',
                AnalyticsConfiguration::MATOMO_TOKEN_VARIABLE,
            );
        }

        return null;
    }
}
