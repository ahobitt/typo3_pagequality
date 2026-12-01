<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analytics\SearchConsole;

use Ahobitt\PageQuality\Analytics\AnalyticsConfiguration;
use Ahobitt\PageQuality\Exception\AnalyticsRequestFailedException;
use TYPO3\CMS\Core\Http\RequestFactory;

/**
 * Calls the Search Analytics query endpoint.
 *
 * The usual failures are turned into messages that say what to do, above all
 * the most common set-up mistake: a service account that was never added to
 * the property in Search Console.
 */
final readonly class SearchConsoleClient
{
    public const QUOTA_EXCEEDED = 1758300429;

    private const ENDPOINT = 'https://www.googleapis.com/webmasters/v3/sites/%s/searchAnalytics/query';

    public function __construct(
        private RequestFactory $requestFactory,
        private ServiceAccountTokenProvider $tokenProvider,
        private AnalyticsConfiguration $configuration,
    ) {}

    /**
     * @param array<string, mixed> $query
     * @return list<array<string, mixed>> The rows; empty when there is no data
     * @throws AnalyticsRequestFailedException
     */
    public function query(array $query): array
    {
        $token = $this->tokenProvider->getAccessToken();
        $property = $this->configuration->getSearchConsoleProperty();

        try {
            $response = $this->requestFactory->request(sprintf(self::ENDPOINT, rawurlencode($property)), 'POST', [
                'headers' => [
                    'Authorization' => 'Bearer ' . $token,
                    'Content-Type' => 'application/json',
                ],
                'body' => json_encode($query, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'timeout' => $this->configuration->getSearchConsoleTimeout(),
                'http_errors' => false,
            ]);
        } catch (\Throwable $exception) {
            throw new AnalyticsRequestFailedException(
                str_replace($token, '[redacted]', 'Search Console could not be reached: ' . $exception->getMessage()),
                1758300020,
            );
        }

        $status = $response->getStatusCode();
        $decoded = json_decode((string)$response->getBody(), true);
        $decoded = is_array($decoded) ? $decoded : [];

        $googleMessage = is_string($decoded['error']['message'] ?? null) ? $decoded['error']['message'] : '';

        // 403 has two common causes that need opposite fixes: the API is not
        // enabled in the Cloud project, or the account was never added to the
        // property. Sending an administrator to the wrong console wastes an
        // afternoon, so the two are told apart.
        if ($status === 403 && preg_match('/has not been used|is disabled|SERVICE_DISABLED/i', $googleMessage) === 1) {
            throw new AnalyticsRequestFailedException(
                'The Google Search Console API is not enabled in the Cloud project of the service account. '
                . 'Enable it in the Google Cloud Console under "APIs & Services".',
                1758300023,
            );
        }

        if ($status === 403) {
            throw new AnalyticsRequestFailedException(sprintf(
                'The service account %s has no access to the property "%s". Add it as a user in Search Console '
                . '(Settings > Users and permissions); read access is enough.',
                $this->tokenProvider->getServiceAccountEmail() ?: '(unknown)',
                $property,
            ), 1758300021);
        }

        if ($status === 429) {
            throw new AnalyticsRequestFailedException(
                'The Search Console quota is exhausted for now. The next run will try again.',
                self::QUOTA_EXCEEDED,
            );
        }

        if ($status !== 200) {
            throw new AnalyticsRequestFailedException(
                trim(sprintf('Search Console answered with HTTP %d. %s', $status, $googleMessage)),
                1758300022,
            );
        }

        $rows = $decoded['rows'] ?? [];

        return is_array($rows) ? array_values(array_filter($rows, 'is_array')) : [];
    }
}
