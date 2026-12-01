<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analytics\Matomo;

use Ahobitt\PageQuality\Analytics\AnalyticsConfiguration;
use Ahobitt\PageQuality\Exception\AnalyticsRequestFailedException;
use TYPO3\CMS\Core\Http\RequestFactory;

/**
 * Calls the Matomo Reporting API.
 *
 * Every parameter travels in the POST body, the token included, so it never
 * appears in a URL - and with that never in a proxy log, a web server access
 * log or a browser history. Anything that could echo the token back, such as
 * an error message, is redacted before it leaves this class.
 */
final readonly class MatomoClient
{
    public function __construct(
        private RequestFactory $requestFactory,
        private AnalyticsConfiguration $configuration,
    ) {}

    /**
     * @param array<string, scalar> $parameters
     * @return array<mixed>
     * @throws AnalyticsRequestFailedException
     */
    public function call(string $method, array $parameters): array
    {
        $token = $this->configuration->getMatomoToken();
        $url = $this->configuration->getMatomoBaseUrl() . '/index.php';

        try {
            $response = $this->requestFactory->request($url, 'POST', [
                'form_params' => ['module' => 'API', 'method' => $method, 'format' => 'JSON']
                    + $parameters
                    + ['token_auth' => $token],
                'timeout' => $this->configuration->getMatomoTimeout(),
                'http_errors' => false,
            ]);
        } catch (\Throwable $exception) {
            throw new AnalyticsRequestFailedException(
                $this->redact(sprintf('Matomo could not be reached: %s', $exception->getMessage()), $token),
                1758200001,
            );
        }

        if ($response->getStatusCode() !== 200) {
            throw new AnalyticsRequestFailedException(
                sprintf('Matomo answered with HTTP %d.', $response->getStatusCode()),
                1758200002,
            );
        }

        $decoded = json_decode((string)$response->getBody(), true);
        if (!is_array($decoded)) {
            throw new AnalyticsRequestFailedException('Matomo returned a malformed response.', 1758200003);
        }

        // Matomo reports access problems - a wrong token, missing view access -
        // with HTTP 200 and an error object, not with an error status.
        if (($decoded['result'] ?? null) === 'error') {
            $message = is_string($decoded['message'] ?? null) ? $decoded['message'] : 'unknown error';

            throw new AnalyticsRequestFailedException(
                $this->redact('Matomo reported an error: ' . $message, $token),
                1758200004,
            );
        }

        return $decoded;
    }

    private function redact(string $message, string $token): string
    {
        return $token === '' ? $message : str_replace($token, '[redacted]', $message);
    }
}
