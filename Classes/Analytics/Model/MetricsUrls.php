<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analytics\Model;

/**
 * Under which address each kind of source knows a page.
 *
 * Matomo counts the address that was actually opened. Search Console groups by
 * the canonical. The two usually agree; where they do not, each source is
 * asked under its own.
 */
final readonly class MetricsUrls
{
    public function __construct(
        public string $visitedUrl,
        public string $searchUrl,
        /**
         * The canonical names a different page, so search data for this
         * content is reported under that page, not this one.
         */
        public bool $canonicalPointsElsewhere = false,
    ) {}
}
