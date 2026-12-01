<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Tests\Unit\Ai;

use Ahobitt\PageQuality\Ai\OllamaClient;
use Ahobitt\PageQuality\Exception\AiRequestFailedException;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * How answers are read, in both dialects.
 *
 * The methods under test touch no collaborator, so the client is instantiated
 * without its constructor.
 */
final class OllamaClientTest extends UnitTestCase
{
    #[Test]
    public function aNativeAnswerIsRead(): void
    {
        self::assertSame(
            '{"suggestions":["a"]}',
            $this->invoke('extractNativeContent', ['message' => ['content' => '{"suggestions":["a"]}']]),
        );
    }

    /**
     * The exact response documented in Ollama issue #15288 for gemma4:26b on
     * the OpenAI compatible endpoint: an empty content, the whole text in
     * "reasoning". An earlier version reported this only as "empty message".
     */
    #[Test]
    public function aThinkingModelOnTheOpenAiEndpointIsExplained(): void
    {
        $this->expectException(AiRequestFailedException::class);
        $this->expectExceptionMessageMatches('/Gemma 4.*ai\.apiMode to "ollama"/s');

        $this->invoke('extractOpenAiContent', [
            'choices' => [[
                'message' => ['role' => 'assistant', 'content' => '', 'reasoning' => 'The user is asking...'],
                'finish_reason' => 'stop',
            ]],
        ]);
    }

    #[Test]
    public function theDeepSeekSpellingOfReasoningIsRecognisedToo(): void
    {
        $this->expectExceptionMessageMatches('/reasoning field/');

        $this->invoke('extractOpenAiContent', [
            'choices' => [['message' => ['content' => '', 'reasoning_content' => '...'], 'finish_reason' => 'stop']],
        ]);
    }

    #[Test]
    public function anExhaustedTokenBudgetIsExplained(): void
    {
        $this->expectExceptionMessageMatches('/Raise ai\.maxTokens/');

        $this->invoke('extractNativeContent', ['message' => ['content' => ''], 'done_reason' => 'length']);
    }

    #[Test]
    public function markdownFencesAreRemoved(): void
    {
        self::assertSame(
            '{"suggestions":["a"]}',
            $this->invoke('extractNativeContent', ['message' => ['content' => "```json\n{\"suggestions\":[\"a\"]}\n```"]]),
        );
    }

    /**
     * @param array<string, mixed> $response
     */
    private function invoke(string $method, array $response): string
    {
        $subject = (new \ReflectionClass(OllamaClient::class))->newInstanceWithoutConstructor();

        return (new \ReflectionMethod($subject, $method))->invoke($subject, $response);
    }
}
