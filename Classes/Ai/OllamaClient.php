<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Ai;

use Ahobitt\PageQuality\Exception\AiRequestFailedException;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use TYPO3\CMS\Core\Http\RequestFactory;

/**
 * Talks to the on-premise inference server.
 *
 * Two wire formats, one call. The native Ollama API is the default: it is the
 * only one that can switch off the thinking mode of models such as Gemma 4.
 * Over the OpenAI compatible endpoint those models answer with an empty
 * "content" and put the whole text into a separate "reasoning" field - a known
 * Ollama behaviour, and the reason an earlier version of this class reported
 * "empty message" although the model had produced text.
 *
 * The OpenAI format stays for servers that are not Ollama.
 *
 * The last exchange is kept so the command line check can show exactly what
 * was sent and what came back.
 */
final class OllamaClient implements LoggerAwareInterface
{
    use LoggerAwareTrait;

    private const NATIVE_PATH = '/api/chat';
    private const OPENAI_PATH = '/v1/chat/completions';

    /**
     * @var array{url: string, request: array<string, mixed>, status: int, body: string}|null
     */
    private ?array $lastExchange = null;

    public function __construct(
        private readonly RequestFactory $requestFactory,
        private readonly AiConfiguration $configuration,
    ) {}

    /**
     * Sends a chat and returns the assistant's text.
     *
     * @param list<array{role: string, content: string}> $messages
     * @param array<string, mixed> $jsonSchema The answer is constrained to this
     * @throws AiRequestFailedException
     */
    public function complete(array $messages, array $jsonSchema, float $temperature): string
    {
        $native = $this->configuration->getApiMode() === AiConfiguration::API_MODE_OLLAMA;

        $url = $this->configuration->getBaseUrl() . ($native ? self::NATIVE_PATH : self::OPENAI_PATH);
        $payload = $native
            ? $this->buildNativePayload($messages, $jsonSchema, $temperature)
            : $this->buildOpenAiPayload($messages, $jsonSchema, $temperature);

        $response = $this->send($url, $payload, $native);

        return $native ? $this->extractNativeContent($response) : $this->extractOpenAiContent($response);
    }

    /**
     * @return array{url: string, request: array<string, mixed>, status: int, body: string}|null
     */
    public function getLastExchange(): ?array
    {
        return $this->lastExchange;
    }

    /**
     * @param list<array{role: string, content: string}> $messages
     * @param array<string, mixed> $jsonSchema
     * @return array<string, mixed>
     */
    private function buildNativePayload(array $messages, array $jsonSchema, float $temperature): array
    {
        return [
            'model' => $this->configuration->getTextModel(),
            'messages' => $messages,
            'stream' => false,
            // The whole point of the native API here.
            'think' => false,
            'format' => $jsonSchema,
            'options' => [
                'temperature' => $temperature,
                'num_predict' => $this->configuration->getMaxTokens(),
                'num_ctx' => $this->configuration->getContextLength(),
            ],
        ];
    }

    /**
     * @param list<array{role: string, content: string}> $messages
     * @param array<string, mixed> $jsonSchema
     * @return array<string, mixed>
     */
    private function buildOpenAiPayload(array $messages, array $jsonSchema, float $temperature): array
    {
        return [
            'model' => $this->configuration->getTextModel(),
            'messages' => $messages,
            'temperature' => $temperature,
            'max_tokens' => $this->configuration->getMaxTokens(),
            // Honoured by some thinking models on this endpoint (Qwen 3.5), not
            // by all (Gemma 4) - which is why "ollama" is the default mode.
            'reasoning_effort' => 'none',
            'response_format' => [
                'type' => 'json_schema',
                'json_schema' => [
                    'name' => 'suggestions',
                    'strict' => true,
                    'schema' => $jsonSchema,
                ],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     * @throws AiRequestFailedException
     */
    private function send(string $url, array $payload, bool $native): array
    {
        $headers = ['Content-Type' => 'application/json'];
        $token = $this->configuration->getAuthorizationToken();
        if ($token !== '') {
            $headers['Authorization'] = 'Bearer ' . $token;
        }

        $this->lastExchange = ['url' => $url, 'request' => $payload, 'status' => 0, 'body' => ''];

        try {
            $response = $this->requestFactory->request($url, 'POST', [
                'headers' => $headers,
                'body' => json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                // A locally hosted model can take a long time on a cold start
                // while the weights are loaded into VRAM.
                'timeout' => $this->configuration->getRequestTimeout(),
                'http_errors' => false,
            ]);
        } catch (\Throwable $exception) {
            $this->logger?->warning('AI request failed', ['url' => $url, 'exception' => $exception]);

            throw new AiRequestFailedException(
                sprintf('The AI service could not be reached at %s: %s', $url, $exception->getMessage()),
                1758100101,
                $exception,
            );
        }

        $body = (string)$response->getBody();
        $this->lastExchange['status'] = $response->getStatusCode();
        $this->lastExchange['body'] = $body;

        if ($response->getStatusCode() === 404 && $native) {
            throw new AiRequestFailedException(
                'The AI service answered HTTP 404 on the native Ollama API. If a gateway sits in front of '
                . 'Ollama and only exposes the OpenAI compatible endpoint, set ai.apiMode to "openai".',
                1758100105,
            );
        }

        if ($response->getStatusCode() !== 200) {
            throw new AiRequestFailedException(
                sprintf('The AI service answered with HTTP %d: %s', $response->getStatusCode(), mb_substr($body, 0, 300)),
                1758100102,
            );
        }

        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            throw new AiRequestFailedException('The AI service returned a malformed response.', 1758100103);
        }

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    /**
     * @param array<string, mixed> $response
     * @throws AiRequestFailedException
     */
    private function extractNativeContent(array $response): string
    {
        $message = is_array($response['message'] ?? null) ? $response['message'] : [];
        $content = is_string($message['content'] ?? null) ? trim($message['content']) : '';

        if ($content !== '') {
            return $this->stripFences($content);
        }

        $thinking = is_string($message['thinking'] ?? null) ? $message['thinking'] : '';
        $doneReason = is_string($response['done_reason'] ?? null) ? $response['done_reason'] : '';

        throw new AiRequestFailedException($this->explainEmptyAnswer($thinking !== '', $doneReason), 1758100104);
    }

    /**
     * @param array<string, mixed> $response
     * @throws AiRequestFailedException
     */
    private function extractOpenAiContent(array $response): string
    {
        $choice = is_array($response['choices'][0] ?? null) ? $response['choices'][0] : [];
        $message = is_array($choice['message'] ?? null) ? $choice['message'] : [];
        $content = is_string($message['content'] ?? null) ? trim($message['content']) : '';

        if ($content !== '') {
            return $this->stripFences($content);
        }

        $reasoning = ($message['reasoning'] ?? '') !== '' || ($message['reasoning_content'] ?? '') !== '';
        $finishReason = is_string($choice['finish_reason'] ?? null) ? $choice['finish_reason'] : '';

        throw new AiRequestFailedException($this->explainEmptyAnswer($reasoning, $finishReason), 1758100104);
    }

    /**
     * "Empty message" alone says nothing. The two causes that actually occur
     * are named, together with what to change.
     */
    private function explainEmptyAnswer(bool $onlyReasoning, string $stopReason): string
    {
        if ($onlyReasoning) {
            return 'The model answered only in its reasoning field. This is how thinking models such as '
                . 'Gemma 4 behave on the OpenAI compatible endpoint. Set ai.apiMode to "ollama", which '
                . 'switches thinking off.';
        }

        if ($stopReason === 'length') {
            return 'The model ran out of tokens before answering. Raise ai.maxTokens.';
        }

        return sprintf(
            'The AI service returned an empty message (stop reason: %s).',
            $stopReason !== '' ? $stopReason : 'unknown',
        );
    }

    /**
     * Some models wrap JSON in markdown fences despite being told not to.
     */
    private function stripFences(string $content): string
    {
        return trim((string)preg_replace('/^```(?:json)?\s*|\s*```$/m', '', $content));
    }
}
