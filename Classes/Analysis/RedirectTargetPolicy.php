<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analysis;

/**
 * Decides whether the analysis may follow a redirect to a given address.
 *
 * Only addresses on a host that belongs to one of the configured sites are
 * allowed. Without this rule, any page that redirects - a redirect record, a
 * shortcut, a link to an external URL - would make the web server fetch an
 * address chosen by whoever edits that page, and show parts of the answer in
 * the report. That includes addresses inside the server's own network.
 *
 * Hosts are compared together with the port, so a different service on the
 * same machine does not pass. The default ports 80 and 443 count as no port,
 * so the usual http to https redirect stays allowed.
 *
 * Kept free of TYPO3 and HTTP client types so the rule can be tested directly.
 */
final readonly class RedirectTargetPolicy
{
    private const ALLOWED_SCHEMES = ['http', 'https'];
    private const DEFAULT_PORTS = [80, 443];

    /**
     * @var list<string>
     */
    private array $allowedAuthorities;

    /**
     * @param iterable<string|null> $urls Addresses whose host and port may be
     *        redirected to, typically the bases of all configured sites
     */
    public function __construct(iterable $urls)
    {
        $authorities = [];
        foreach ($urls as $url) {
            $authority = $url === null ? null : self::authorityOf($url);
            if ($authority !== null) {
                $authorities[] = $authority;
            }
        }

        $this->allowedAuthorities = array_values(array_unique($authorities));
    }

    public function allows(string $url): bool
    {
        $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
        if (!in_array($scheme, self::ALLOWED_SCHEMES, true)) {
            return false;
        }

        $authority = self::authorityOf($url);

        return $authority !== null && in_array($authority, $this->allowedAuthorities, true);
    }

    /**
     * Host and non-default port in comparable form, or null for an address
     * without a host.
     */
    public static function authorityOf(string $url): ?string
    {
        $parts = parse_url(trim($url));
        if (!is_array($parts)) {
            return null;
        }

        $host = rtrim(strtolower($parts['host'] ?? ''), '.');
        if ($host === '') {
            return null;
        }

        $port = $parts['port'] ?? null;

        return $port === null || in_array($port, self::DEFAULT_PORTS, true) ? $host : $host . ':' . $port;
    }
}
