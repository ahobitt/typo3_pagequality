<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Tests\Unit\Analysis;

use Ahobitt\PageQuality\Analysis\PreviewTokenService;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class PreviewTokenServiceTest extends UnitTestCase
{
    private const URL_A = 'https://www.example.org/studium/lehramt';
    private const URL_B = 'https://www.example.org/intern/entwurf';

    private PreviewTokenService $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] = str_repeat('a', 96);
        $this->subject = new PreviewTokenService(new HashService());
    }

    #[Test]
    public function aFreshTokenResolvesForItsOwnUrl(): void
    {
        $token = $this->subject->createToken(123, 0, self::URL_A);

        self::assertSame(
            ['pageUid' => 123, 'languageId' => 0],
            $this->subject->resolveClaimForUri($token, self::URL_A),
        );
    }

    /**
     * The regression this class exists for: an earlier version read the page
     * uid out of the token and validated against that very value, so a token
     * issued for one hidden page unlocked any other.
     */
    #[Test]
    public function aTokenCannotBeReplayedAgainstAnotherUrl(): void
    {
        $token = $this->subject->createToken(123, 0, self::URL_A);

        self::assertNull($this->subject->resolveClaimForUri($token, self::URL_B));
    }

    #[Test]
    public function aTamperedPageUidBreaksTheSignature(): void
    {
        $token = $this->subject->createToken(123, 0, self::URL_A);
        $tampered = preg_replace('/^123/', '456', $token) ?? '';

        self::assertNull($this->subject->resolveClaimForUri($tampered, self::URL_A));
    }

    #[Test]
    public function aTamperedSignatureIsRejected(): void
    {
        $token = $this->subject->createToken(123, 0, self::URL_A);

        self::assertNull($this->subject->resolveClaimForUri(substr($token, 0, -1) . 'x', self::URL_A));
    }

    #[Test]
    public function garbageIsRejected(): void
    {
        self::assertNull($this->subject->resolveClaimForUri('not-a-token', self::URL_A));
    }

    #[Test]
    public function anExpiredTokenIsRejected(): void
    {
        $payload = sprintf('%d:%d:%d', 123, 0, time() - 10);
        $normalise = new \ReflectionMethod($this->subject, 'normaliseUri');
        $sign = new \ReflectionMethod($this->subject, 'sign');
        $signature = $sign->invoke($this->subject, $payload, $normalise->invoke($this->subject, self::URL_A));

        self::assertNull($this->subject->resolveClaimForUri($payload . ':' . $signature, self::URL_A));
    }

    /**
     * A slash appending or protocol upgrading redirect must not invalidate the
     * token, or the second request would fail for a reason unrelated to
     * permissions.
     */
    #[Test]
    public function harmlessUrlVariationsStillResolve(): void
    {
        $token = $this->subject->createToken(123, 0, self::URL_A);

        self::assertNotNull($this->subject->resolveClaimForUri($token, self::URL_A . '/'));
        self::assertNotNull($this->subject->resolveClaimForUri($token, str_replace('https', 'http', self::URL_A)));
        self::assertNotNull($this->subject->resolveClaimForUri($token, new Uri(self::URL_A)));
    }

    #[Test]
    public function theTokenParameterItselfIsNotPartOfWhatItSigns(): void
    {
        $token = $this->subject->createToken(123, 0, self::URL_A);
        $urlWithToken = self::URL_A . '?' . PreviewTokenService::QUERY_PARAMETER . '=' . rawurlencode($token);

        self::assertNotNull($this->subject->resolveClaimForUri($token, $urlWithToken));
    }

    #[Test]
    public function otherQueryParametersArePartOfTheBinding(): void
    {
        $token = $this->subject->createToken(9, 0, 'https://www.example.org/suche?q=abc');

        self::assertNull($this->subject->resolveClaimForUri($token, 'https://www.example.org/suche?q=xyz'));
        self::assertNotNull($this->subject->resolveClaimForUri($token, 'https://www.example.org/suche?q=abc'));
    }
}
