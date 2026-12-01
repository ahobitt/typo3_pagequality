<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Model;

final readonly class BrokenLink
{
    public function __construct(
        public string $url,
        public string $linkTitle,
        public string $linkType,
        public string $tableName,
        public int $recordUid,
    ) {}

    public function format(): string
    {
        $label = $this->linkTitle !== '' ? $this->linkTitle : $this->url;

        return $this->linkTitle !== '' ? sprintf('%s (%s)', $label, $this->url) : $label;
    }
}
