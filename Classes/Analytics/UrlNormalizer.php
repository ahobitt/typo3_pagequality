<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analytics;

/**
 * A comparison key for page addresses.
 *
 * The same page reaches TYPO3, Matomo and Google in slightly different
 * spellings - with or without trailing slash, percent-encoded or not, over
 * http or https, with tracking parameters. Compared as strings they would not
 * match and a busy page would show "no data". The key keeps what identifies a
 * page (host and path) and drops what does not.
 *
 * Query strings are dropped on purpose: several tracked variants of one page
 * ("?utm_source=...") are then counted together, which is what an editor
 * means by "this page".
 */
final readonly class UrlNormalizer
{
    public function normalize(string $url): string
    {
        $parts = parse_url(trim($url));
        if ($parts === false || !isset($parts['host'])) {
            return $this->normalizePath($url);
        }

        return strtolower($parts['host']) . $this->normalizePath($parts['path'] ?? '');
    }

    /**
     * Path only, for sources that report no host.
     */
    public function normalizePath(string $path): string
    {
        $path = (string)(parse_url($path, PHP_URL_PATH) ?? $path);
        $path = '/' . trim(rawurldecode($path), '/');

        return $path === '/' ? '' : $path;
    }
}
