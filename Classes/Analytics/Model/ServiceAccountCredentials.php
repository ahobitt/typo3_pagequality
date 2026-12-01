<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analytics\Model;

/**
 * The parts of a Google service account key that the token exchange needs.
 *
 * Holds a private key, so it hides it from var_dump(), debug toolbars and
 * exception traces that print objects.
 */
final readonly class ServiceAccountCredentials
{
    public function __construct(
        public string $clientEmail,
        #[\SensitiveParameter]
        public string $privateKey,
        public string $privateKeyId = '',
    ) {}

    /**
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return [
            'clientEmail' => $this->clientEmail,
            'privateKey' => '[redacted]',
            'privateKeyId' => $this->privateKeyId,
        ];
    }
}
