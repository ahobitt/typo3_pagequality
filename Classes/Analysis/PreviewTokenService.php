<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analysis;

use Psr\Http\Message\UriInterface;
use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\CMS\Core\Http\Uri;

/**
 * Signed, short lived permission to render one page that is not publicly
 * visible yet.
 *
 * The signature covers the target URL, not just the page uid. An earlier
 * version signed the uid alone, which made the check tautological: the
 * middleware read the uid out of the token and then verified the token against
 * that very uid, so a token issued for one hidden page unlocked any other.
 * The middleware runs before page resolution and knows only the URL, so the URL
 * is what has to be signed.
 *
 * The page uid travels along as signed payload, used solely to look up the
 * frontend groups of the page. It is not what authorises the request.
 */
final readonly class PreviewTokenService
{
    public const QUERY_PARAMETER = 'tx_uepagequality_preview';

    private const SECRET_SCOPE = 'ue_pagequality/preview';
    private const LIFETIME_IN_SECONDS = 300;

    public function __construct(private HashService $hashService) {}

    public function createToken(int $pageUid, int $languageId, string $targetUri): string
    {
        $expiresAt = time() + self::LIFETIME_IN_SECONDS;
        $payload = sprintf('%d:%d:%d', $pageUid, $languageId, $expiresAt);

        return $payload . ':' . $this->sign($payload, $this->normaliseUri($targetUri));
    }

    /**
     * @return array{pageUid: int, languageId: int}|null The signed claim, or
     *         null when the token does not belong to this URL, is expired or
     *         was tampered with
     */
    public function resolveClaimForUri(string $token, UriInterface|string $requestUri): ?array
    {
        $parts = explode(':', $token);
        if (count($parts) !== 4) {
            return null;
        }

        [$pageUid, $languageId, $expiresAt, $signature] = $parts;

        if (!is_numeric($pageUid) || !is_numeric($languageId) || !is_numeric($expiresAt)) {
            return null;
        }

        if ((int)$expiresAt < time()) {
            return null;
        }

        $payload = sprintf('%d:%d:%d', (int)$pageUid, (int)$languageId, (int)$expiresAt);
        $expected = $this->sign($payload, $this->normaliseUri($requestUri));

        if (!hash_equals($expected, $signature)) {
            return null;
        }

        return ['pageUid' => (int)$pageUid, 'languageId' => (int)$languageId];
    }

    private function sign(string $payload, string $normalisedUri): string
    {
        return $this->hashService->hmac($payload . '|' . $normalisedUri, self::SECRET_SCOPE);
    }

    /**
     * Host, path and the remaining query parameters.
     *
     * Scheme and port are left out so an http to https redirect does not
     * invalidate the token, and the trailing slash is normalised so a
     * slash-appending redirect does not either. The preview parameter itself is
     * removed - it cannot be part of what it signs.
     */
    private function normaliseUri(UriInterface|string $uri): string
    {
        $uri = $uri instanceof UriInterface ? $uri : new Uri($uri);

        $queryParameters = [];
        parse_str($uri->getQuery(), $queryParameters);
        unset($queryParameters[self::QUERY_PARAMETER]);
        ksort($queryParameters);

        $path = '/' . trim($uri->getPath(), '/');
        $query = $queryParameters === [] ? '' : '?' . http_build_query($queryParameters);

        return strtolower($uri->getHost()) . $path . $query;
    }
}
