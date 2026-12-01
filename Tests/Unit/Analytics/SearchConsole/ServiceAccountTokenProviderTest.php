<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Tests\Unit\Analytics\SearchConsole;

use Ahobitt\PageQuality\Analytics\Model\ServiceAccountCredentials;
use Ahobitt\PageQuality\Analytics\SearchConsole\ServiceAccountTokenProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * The signed assertion, verified the way Google verifies it.
 *
 * The key pair is generated at run time. A private key committed to the
 * repository - even a throwaway test key - is exactly what secret scanners
 * are right to flag.
 */
final class ServiceAccountTokenProviderTest extends UnitTestCase
{
    private const EMAIL = 'pagequality@example-project.iam.gserviceaccount.com';

    #[Test]
    public function theAssertionIsSignedVerifiably(): void
    {
        [$privateKey, $publicKey] = $this->generateKeyPair();

        [$header, $claims, $signature] = explode('.', $this->assertion($privateKey));

        self::assertSame(1, openssl_verify($header . '.' . $claims, $this->decode($signature), $publicKey, OPENSSL_ALGO_SHA256));
    }

    /**
     * Only the read-only scope, only for itself: no "sub", so the service
     * account never acts on behalf of a person.
     */
    #[Test]
    public function theClaimsAskForReadOnlyAccessOnly(): void
    {
        [$privateKey] = $this->generateKeyPair();

        $claims = json_decode($this->decode(explode('.', $this->assertion($privateKey))[1]), true);

        self::assertSame(self::EMAIL, $claims['iss']);
        self::assertSame('https://www.googleapis.com/auth/webmasters.readonly', $claims['scope']);
        self::assertSame('https://oauth2.googleapis.com/token', $claims['aud']);
        self::assertSame(3600, $claims['exp'] - $claims['iat']);
        self::assertFalse(array_key_exists('sub', $claims));
    }

    #[Test]
    public function theHeaderNamesTheKey(): void
    {
        [$privateKey] = $this->generateKeyPair();

        $header = json_decode($this->decode(explode('.', $this->assertion($privateKey))[0]), true);

        self::assertSame(['alg' => 'RS256', 'typ' => 'JWT', 'kid' => 'key-1'], $header);
    }

    #[Test]
    public function credentialsHideTheKeyFromDebugOutput(): void
    {
        [$privateKey] = $this->generateKeyPair();

        self::assertFalse(str_contains(print_r(new ServiceAccountCredentials(self::EMAIL, $privateKey), true), 'PRIVATE KEY'));
    }

    private function assertion(string $privateKey): string
    {
        $subject = (new \ReflectionClass(ServiceAccountTokenProvider::class))->newInstanceWithoutConstructor();

        return $subject->buildAssertion(new ServiceAccountCredentials(self::EMAIL, $privateKey, 'key-1'), 1790000000);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function generateKeyPair(): array
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        self::assertNotFalse($key);

        openssl_pkey_export($key, $privateKey);
        $details = openssl_pkey_get_details($key);
        if ($details === false) {
            self::fail('Could not read the public key of the generated test key.');
        }

        return [(string)$privateKey, (string)$details['key']];
    }

    private function decode(string $part): string
    {
        return (string)base64_decode(strtr($part, '-_', '+/') . str_repeat('=', (4 - strlen($part) % 4) % 4));
    }
}
