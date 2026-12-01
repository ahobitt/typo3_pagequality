<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Ai;

use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;

/**
 * Typed access to the extension configuration.
 *
 * The bearer token may be supplied through the environment variable
 * UE_PAGEQUALITY_AI_TOKEN so it never has to be stored in the database or in
 * version control.
 */
final readonly class AiConfiguration
{
    private const TOKEN_ENVIRONMENT_VARIABLE = 'UE_PAGEQUALITY_AI_TOKEN';
    private const DEFAULT_TIMEOUT = 60;
    private const DEFAULT_RATE_LIMIT = 30;
    private const DEFAULT_CONTEXT_LENGTH = 8192;
    private const DEFAULT_MAX_TOKENS = 1000;
    private const MAXIMUM_SITE_DESCRIPTION_LENGTH = 300;

    public const API_MODE_OLLAMA = 'ollama';
    public const API_MODE_OPENAI = 'openai';

    public function __construct(private ExtensionConfiguration $extensionConfiguration) {}

    public function isEnabled(): bool
    {
        return (bool)$this->get('ai/enabled')
            && $this->getBaseUrl() !== ''
            && $this->getTextModel() !== '';
    }

    public function getBaseUrl(): string
    {
        return rtrim((string)$this->get('ai/baseUrl'), '/');
    }

    public function getTextModel(): string
    {
        return trim((string)$this->get('ai/textModel'));
    }

    /**
     * Who the website belongs to, as one sentence for the prompt - e.g. "the
     * website of a German university". Empty keeps the prompt neutral.
     *
     * Whitespace is collapsed and the length capped: the value ends up in
     * every request, and a pasted paragraph would crowd out the page text.
     */
    public function getSiteDescription(): string
    {
        $value = preg_replace('/\s+/u', ' ', trim((string)$this->get('ai/siteDescription')));

        return mb_substr((string)$value, 0, self::MAXIMUM_SITE_DESCRIPTION_LENGTH);
    }

    public function getRequestTimeout(): int
    {
        $value = $this->get('ai/requestTimeout');

        return is_numeric($value) && (int)$value > 0 ? (int)$value : self::DEFAULT_TIMEOUT;
    }

    /**
     * Which wire format to speak.
     *
     * "ollama" - the native /api/chat - is the default, because it is the only
     * one that can switch off the thinking mode of models such as Gemma 4.
     * Over the OpenAI compatible endpoint those models return an empty answer
     * and put everything into a separate reasoning field. "openai" remains for
     * servers that are not Ollama (vLLM, LiteLLM, a gateway in front).
     */
    public function getApiMode(): string
    {
        $value = strtolower(trim((string)$this->get('ai/apiMode')));

        return $value === self::API_MODE_OPENAI ? self::API_MODE_OPENAI : self::API_MODE_OLLAMA;
    }

    /**
     * Context window per request. Ollama's own default is small enough to cut
     * a longer page text off silently; the native API can raise it per call.
     */
    public function getContextLength(): int
    {
        $value = $this->get('ai/contextLength');

        return is_numeric($value) && (int)$value > 0 ? (int)$value : self::DEFAULT_CONTEXT_LENGTH;
    }

    public function getMaxTokens(): int
    {
        $value = $this->get('ai/maxTokens');

        return is_numeric($value) && (int)$value > 0 ? (int)$value : self::DEFAULT_MAX_TOKENS;
    }

    public function getRateLimitPerHour(): int
    {
        $value = $this->get('ai/rateLimit');

        return is_numeric($value) && (int)$value > 0 ? (int)$value : self::DEFAULT_RATE_LIMIT;
    }

    public function getAuthorizationToken(): string
    {
        $configured = trim((string)$this->get('ai/token'));
        if ($configured !== '') {
            return $configured;
        }

        $fromEnvironment = getenv(self::TOKEN_ENVIRONMENT_VARIABLE);

        return is_string($fromEnvironment) ? trim($fromEnvironment) : '';
    }

    private function get(string $path): mixed
    {
        try {
            return $this->extensionConfiguration->get('ue_pagequality', $path);
        } catch (\Throwable) {
            return null;
        }
    }
}
