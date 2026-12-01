<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Model;

final readonly class MetaDescriptionSuggestion
{
    public function __construct(
        public string $text,
        public int $length,
        public bool $withinRecommendedLength,
    ) {}

    /**
     * @return array{text: string, length: int, withinRecommendedLength: bool}
     */
    public function toArray(): array
    {
        return [
            'text' => $this->text,
            'length' => $this->length,
            'withinRecommendedLength' => $this->withinRecommendedLength,
        ];
    }
}
