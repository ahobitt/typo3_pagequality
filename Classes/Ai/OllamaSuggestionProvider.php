<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Ai;

use Ahobitt\PageQuality\Check\Seo\MetaDescriptionCheck;
use Ahobitt\PageQuality\Exception\AiRequestFailedException;
use Ahobitt\PageQuality\Model\MetaDescriptionSuggestion;
use Ahobitt\PageQuality\Model\SuggestionRequest;
use Ahobitt\PageQuality\Model\SuggestionResult;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;

/**
 * Produces meta description suggestions with the locally hosted model.
 *
 * Nothing is ever written to the page record here. The suggestion is offered,
 * an editor accepts it - that is a deliberate design decision, not a
 * limitation.
 */
final readonly class OllamaSuggestionProvider implements SuggestionProviderInterface
{
    private const CACHE_LIFETIME = 3600;
    private const TEMPERATURE = 0.4;

    public function __construct(
        private OllamaClient $client,
        private PromptFactory $promptFactory,
        private AiConfiguration $configuration,
        private FrontendInterface $cache,
    ) {}

    public function isAvailable(): bool
    {
        return $this->configuration->isEnabled();
    }

    public function suggestMetaDescriptions(SuggestionRequest $request, bool $useCache = true): SuggestionResult
    {
        if (!$this->isAvailable()) {
            throw new AiRequestFailedException('AI suggestions are disabled.', 1758100201);
        }

        $siteDescription = $this->configuration->getSiteDescription();

        // Model, prompt version and site description are part of the key:
        // changing any of them must not keep serving answers from before.
        $cacheIdentifier = 'metadesc_' . sha1(implode('|', [
            $request->getContentFingerprint(),
            $this->configuration->getTextModel(),
            PromptFactory::META_DESCRIPTION_PROMPT_VERSION,
            $siteDescription,
        ]));
        // Whatever the cache holds is only trusted as far as it is a list of
        // texts; an entry in an older format is simply asked for again.
        $cached = $useCache ? $this->cache->get($cacheIdentifier) : false;
        $cachedTexts = [];
        if (is_array($cached)) {
            foreach ($cached as $text) {
                if (is_string($text) && $text !== '') {
                    $cachedTexts[] = $text;
                }
            }
        }
        if ($cachedTexts !== []) {
            return $this->buildResult($cachedTexts);
        }

        $content = $this->client->complete(
            [
                ['role' => 'system', 'content' => $this->promptFactory->getMetaDescriptionSystemPrompt($request, $siteDescription)],
                ['role' => 'user', 'content' => $this->promptFactory->getMetaDescriptionUserPrompt($request)],
            ],
            $this->promptFactory->getMetaDescriptionSchema(),
            self::TEMPERATURE,
        );

        $texts = $this->parseSuggestions($content);

        if ($texts === []) {
            throw new AiRequestFailedException('The model returned no usable suggestion.', 1758100202);
        }

        $this->cache->set($cacheIdentifier, $texts, ['ue_pagequality_ai'], self::CACHE_LIFETIME);

        return $this->buildResult($texts);
    }

    /**
     * @return list<string>
     */
    private function parseSuggestions(string $content): array
    {
        $decoded = json_decode($content, true);
        if (!is_array($decoded)) {
            return [];
        }

        $candidates = $decoded['suggestions'] ?? $decoded;
        if (!is_array($candidates)) {
            return [];
        }

        $texts = [];
        foreach ($candidates as $candidate) {
            if (!is_string($candidate)) {
                continue;
            }

            $text = $this->sanitise($candidate);
            if ($text !== '') {
                $texts[] = $text;
            }
        }

        return array_values(array_unique($texts));
    }

    /**
     * Models regularly ignore formatting instructions, so the output is cleaned
     * up rather than trusted.
     */
    private function sanitise(string $text): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
        $text = trim($text, "\"'“”„ ");

        return $text;
    }

    /**
     * @param list<string> $texts
     */
    private function buildResult(array $texts): SuggestionResult
    {
        $suggestions = [];
        foreach ($texts as $text) {
            $length = mb_strlen($text);
            $suggestions[] = new MetaDescriptionSuggestion(
                text: $text,
                length: $length,
                withinRecommendedLength: $length >= MetaDescriptionCheck::MIN_LENGTH
                    && $length <= MetaDescriptionCheck::MAX_LENGTH,
            );
        }

        return new SuggestionResult($suggestions, $this->configuration->getTextModel());
    }
}
