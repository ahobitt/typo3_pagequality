<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Model;

final readonly class SuggestionResult
{
    /**
     * @param list<MetaDescriptionSuggestion> $suggestions
     */
    public function __construct(
        public array $suggestions,
        public string $model,
    ) {}

    /**
     * @return array{model: string, suggestions: list<array{text: string, length: int, withinRecommendedLength: bool}>}
     */
    public function toArray(): array
    {
        return [
            'model' => $this->model,
            'suggestions' => array_map(
                static fn(MetaDescriptionSuggestion $suggestion): array => $suggestion->toArray(),
                $this->suggestions,
            ),
        ];
    }
}
