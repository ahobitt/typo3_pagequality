<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analytics\SearchConsole;

use Ahobitt\PageQuality\Analytics\AnalyticsConfiguration;
use Ahobitt\PageQuality\Analytics\Model\ServiceAccountCredentials;
use Ahobitt\PageQuality\Exception\AnalyticsRequestFailedException;
use TYPO3\CMS\Core\Http\RequestFactory;

/**
 * Obtains a read-only access token for a Google service account.
 *
 * The OAuth 2.0 server-to-server flow: a JWT signed with the service account's
 * private key (RS256) is exchanged for an access token. Signed with OpenSSL
 * directly - Google's client library would pull in dozens of packages for one
 * signature.
 *
 * Only the read-only Search Console scope is ever requested. There is no "sub"
 * claim: the service account acts as itself, never on behalf of a person.
 *
 * The token endpoint is fixed rather than read from the key file, so a
 * tampered file cannot send the signed assertion to someone else's server.
 * Tokens are kept in memory for the run; they live one hour.
 */
final class ServiceAccountTokenProvider
{
    public const SCOPE = 'https://www.googleapis.com/auth/webmasters.readonly';
    public const TOKEN_ENDPOINT = 'https://oauth2.googleapis.com/token';

    private const GRANT_TYPE = 'urn:ietf:params:oauth:grant-type:jwt-bearer';
    private const ASSERTION_LIFETIME = 3600;
    private const EXPIRY_MARGIN = 60;

    private ?string $accessToken = null;
    private int $expiresAt = 0;
    private string $serviceAccountEmail = '';

    public function __construct(
        private readonly RequestFactory $requestFactory,
        private readonly CredentialsLoader $credentialsLoader,
        private readonly AnalyticsConfiguration $configuration,
    ) {}

    /**
     * @throws AnalyticsRequestFailedException
     */
    public function getAccessToken(?int $now = null): string
    {
        $now ??= time();

        if ($this->accessToken !== null && $now < $this->expiresAt) {
            return $this->accessToken;
        }

        $credentials = $this->credentialsLoader->load();
        $this->serviceAccountEmail = $credentials->clientEmail;

        $assertion = $this->buildAssertion($credentials, $now);
        [$token, $lifetime] = $this->exchange($assertion);

        $this->accessToken = $token;
        $this->expiresAt = $now + max(0, $lifetime - self::EXPIRY_MARGIN);

        return $token;
    }

    /**
     * Known after the first token request; used in error messages that tell
     * an administrator which account to grant access to. Not a secret.
     */
    public function getServiceAccountEmail(): string
    {
        return $this->serviceAccountEmail;
    }

    /**
     * @throws AnalyticsRequestFailedException
     */
    public function buildAssertion(ServiceAccountCredentials $credentials, int $now): string
    {
        $header = ['alg' => 'RS256', 'typ' => 'JWT'];
        if ($credentials->privateKeyId !== '') {
            $header['kid'] = $credentials->privateKeyId;
        }

        $claims = [
            'iss' => $credentials->clientEmail,
            'scope' => self::SCOPE,
            'aud' => self::TOKEN_ENDPOINT,
            'iat' => $now,
            'exp' => $now + self::ASSERTION_LIFETIME,
        ];

        $signingInput = $this->base64Url((string)json_encode($header)) . '.' . $this->base64Url((string)json_encode($claims));

        $key = openssl_pkey_get_private($credentials->privateKey);
        if ($key === false) {
            throw new AnalyticsRequestFailedException(
                'The private key in the Search Console key file could not be read.',
                1758300010,
            );
        }

        $signature = '';
        if (!openssl_sign($signingInput, $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new AnalyticsRequestFailedException('The token request could not be signed.', 1758300011);
        }

        return $signingInput . '.' . $this->base64Url($signature);
    }

    /**
     * @return array{0: string, 1: int} Access token and lifetime in seconds
     * @throws AnalyticsRequestFailedException
     */
    private function exchange(#[\SensitiveParameter] string $assertion): array
    {
        try {
            $response = $this->requestFactory->request(self::TOKEN_ENDPOINT, 'POST', [
                'form_params' => ['grant_type' => self::GRANT_TYPE, 'assertion' => $assertion],
                'timeout' => $this->configuration->getSearchConsoleTimeout(),
                'http_errors' => false,
            ]);
        } catch (\Throwable $exception) {
            throw new AnalyticsRequestFailedException(
                str_replace($assertion, '[redacted]', 'Google could not be reached for a token: ' . $exception->getMessage()),
                1758300012,
            );
        }

        $decoded = json_decode((string)$response->getBody(), true);
        $decoded = is_array($decoded) ? $decoded : [];

        $token = is_string($decoded['access_token'] ?? null) ? $decoded['access_token'] : '';

        if ($response->getStatusCode() === 200 && $token === '') {
            throw new AnalyticsRequestFailedException(
                'Google answered the token request without an access token.',
                1758300014,
            );
        }

        if ($response->getStatusCode() !== 200) {
            // Google's own wording - "invalid_grant: Invalid JWT Signature",
            // "account not found" - is the most useful hint there is, and
            // contains no secret.
            $reason = trim(sprintf(
                '%s %s',
                is_string($decoded['error'] ?? null) ? $decoded['error'] : 'HTTP ' . $response->getStatusCode(),
                is_string($decoded['error_description'] ?? null) ? '- ' . $decoded['error_description'] : '',
            ));

            throw new AnalyticsRequestFailedException('Google refused the token request: ' . $reason, 1758300013);
        }

        $lifetime = is_numeric($decoded['expires_in'] ?? null) ? (int)$decoded['expires_in'] : self::ASSERTION_LIFETIME;

        return [$token, $lifetime];
    }

    private function base64Url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
