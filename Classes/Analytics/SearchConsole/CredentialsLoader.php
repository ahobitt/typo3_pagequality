<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analytics\SearchConsole;

use Ahobitt\PageQuality\Analytics\AnalyticsConfiguration;
use Ahobitt\PageQuality\Analytics\Model\ServiceAccountCredentials;
use Ahobitt\PageQuality\Exception\AnalyticsRequestFailedException;
use TYPO3\CMS\Core\Core\Environment;

/**
 * Reads the service account key file named by the environment.
 *
 * Every message says what is wrong and never what the file contains.
 */
final readonly class CredentialsLoader
{
    public function __construct(private AnalyticsConfiguration $configuration) {}

    /**
     * @throws AnalyticsRequestFailedException
     */
    public function load(): ServiceAccountCredentials
    {
        $path = $this->configuration->getSearchConsoleCredentialsFile();
        if ($path === '') {
            throw new AnalyticsRequestFailedException(sprintf(
                'Search Console is enabled, but the environment variable %s is not set.',
                AnalyticsConfiguration::SEARCH_CONSOLE_CREDENTIALS_VARIABLE,
            ), 1758300001);
        }

        return $this->loadFromFile($path, $this->resolvePublicPath());
    }

    /**
     * @param string $publicPath The web root; a key file below it is refused
     * @throws AnalyticsRequestFailedException
     */
    public function loadFromFile(string $path, string $publicPath = ''): ServiceAccountCredentials
    {
        $realPath = realpath($path);
        if ($realPath === false || !is_file($realPath) || !is_readable($realPath)) {
            throw new AnalyticsRequestFailedException(
                'The Search Console key file does not exist or is not readable.',
                1758300002,
            );
        }

        // A key below the web root can be downloaded by anyone who guesses
        // its name. Refusing it here is cheaper than finding out later.
        $realPublicPath = $publicPath !== '' ? realpath($publicPath) : false;
        if ($realPublicPath !== false && str_starts_with($realPath, rtrim($realPublicPath, '/') . '/')) {
            throw new AnalyticsRequestFailedException(
                'The Search Console key file lies inside the web root and could be downloaded. '
                . 'Move it outside the public directory.',
                1758300003,
            );
        }

        $decoded = json_decode((string)file_get_contents($realPath), true);
        if (!is_array($decoded)) {
            throw new AnalyticsRequestFailedException('The Search Console key file is not valid JSON.', 1758300004);
        }

        if (($decoded['type'] ?? null) !== 'service_account') {
            throw new AnalyticsRequestFailedException(
                'The Search Console key file is not a service account key (type must be "service_account").',
                1758300005,
            );
        }

        $email = is_string($decoded['client_email'] ?? null) ? trim($decoded['client_email']) : '';
        $key = is_string($decoded['private_key'] ?? null) ? $decoded['private_key'] : '';

        if ($email === '' || !str_contains($key, 'PRIVATE KEY')) {
            throw new AnalyticsRequestFailedException(
                'The Search Console key file lacks client_email or private_key.',
                1758300006,
            );
        }

        return new ServiceAccountCredentials(
            clientEmail: $email,
            privateKey: $key,
            privateKeyId: is_string($decoded['private_key_id'] ?? null) ? $decoded['private_key_id'] : '',
        );
    }

    private function resolvePublicPath(): string
    {
        try {
            return Environment::getPublicPath();
        } catch (\Throwable) {
            return '';
        }
    }
}
