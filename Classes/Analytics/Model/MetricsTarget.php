<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analytics\Model;

final readonly class MetricsTarget
{
    public function __construct(
        public int $pageUid,
        public int $languageId,
        public MetricsUrls $urls,
    ) {}
}
