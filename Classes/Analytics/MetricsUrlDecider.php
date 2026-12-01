<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analytics;

use Ahobitt\PageQuality\Analytics\Model\MetricsUrls;

/**
 * Chooses the addresses to look a page up under.
 *
 * A canonical is only trusted when it names the page itself. If it points at
 * another page, Google attributes the search data to that other page; taking
 * it over here would count the same impressions twice, once for each.
 */
final readonly class MetricsUrlDecider
{
    public function __construct(private UrlNormalizer $normalizer) {}

    public function decide(string $resolvedUrl, string $canonicalUrl): MetricsUrls
    {
        $canonical = $this->makeAbsolute(trim($canonicalUrl), $resolvedUrl);

        if ($canonical === '') {
            return new MetricsUrls($resolvedUrl, $resolvedUrl);
        }

        if ($this->normalizer->normalize($canonical) === $this->normalizer->normalize($resolvedUrl)) {
            // The same page. Search Console knows it in the canonical spelling.
            return new MetricsUrls($resolvedUrl, $canonical);
        }

        return new MetricsUrls($resolvedUrl, $resolvedUrl, canonicalPointsElsewhere: true);
    }

    private function makeAbsolute(string $url, string $base): string
    {
        if ($url === '' || !str_starts_with($url, '/') || str_starts_with($url, '//')) {
            return $url;
        }

        $parts = parse_url($base);
        if ($parts === false || !isset($parts['host'])) {
            return $url;
        }

        return ($parts['scheme'] ?? 'https') . '://' . $parts['host']
            . (isset($parts['port']) ? ':' . $parts['port'] : '') . $url;
    }
}
