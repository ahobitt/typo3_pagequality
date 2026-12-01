<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Command;

use Ahobitt\PageQuality\Ai\AiConfiguration;
use Ahobitt\PageQuality\Ai\OllamaClient;
use Ahobitt\PageQuality\Ai\PromptFactory;
use Ahobitt\PageQuality\Ai\SuggestionProviderInterface;
use Ahobitt\PageQuality\Analysis\PageDocumentFactoryInterface;
use Ahobitt\PageQuality\Exception\AiRequestFailedException;
use Ahobitt\PageQuality\Exception\PageNotRenderableException;
use Ahobitt\PageQuality\Model\SuggestionRequest;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Runs the meta description suggestion from the command line.
 *
 * The same path as the button in the backend - render the page, build the
 * prompt, ask the model - but with everything visible: which endpoint was
 * called, what was sent, what came back. A failure in the backend is a toast;
 * here it is the raw exchange, which is what diagnosing a model needs.
 *
 * Bypasses the suggestion cache and the per user rate limit, so every run
 * shows what the model does right now.
 */
final class SuggestDescriptionCommand extends Command
{
    private const PREVIEW_LENGTH = 1500;

    public function __construct(
        private readonly SuggestionProviderInterface $suggestionProvider,
        private readonly PageDocumentFactoryInterface $documentFactory,
        private readonly OllamaClient $client,
        private readonly PromptFactory $promptFactory,
        private readonly AiConfiguration $configuration,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('page', 'p', InputOption::VALUE_REQUIRED, 'Uid of the page to suggest a description for')
            ->addOption('language', 'l', InputOption::VALUE_REQUIRED, 'Language uid', '0')
            ->addOption('show-prompt', null, InputOption::VALUE_NONE, 'Print the prompt sent to the model')
            ->addOption('raw', null, InputOption::VALUE_NONE, 'Print the raw request and response');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $pageUid = (int)$input->getOption('page');
        $languageId = (int)$input->getOption('language');

        if ($pageUid <= 0) {
            $io->error('Please pass a page uid, e.g. --page=20');

            return Command::INVALID;
        }

        $io->title(sprintf('Meta description suggestion for page %d, language %d', $pageUid, $languageId));

        $io->definitionList(
            ['Enabled' => $this->configuration->isEnabled() ? 'yes' : 'NO'],
            ['Base URL' => $this->configuration->getBaseUrl() ?: '(not set)'],
            ['Model' => $this->configuration->getTextModel() ?: '(not set)'],
            ['Site description' => $this->configuration->getSiteDescription() ?: '(not set, neutral prompt)'],
            ['API mode' => $this->configuration->getApiMode()],
            ['Context length' => (string)$this->configuration->getContextLength()],
            ['Max tokens' => (string)$this->configuration->getMaxTokens()],
            ['Timeout' => $this->configuration->getRequestTimeout() . ' s'],
            ['Token' => $this->configuration->getAuthorizationToken() !== '' ? 'set' : 'not set'],
        );

        if (!$this->suggestionProvider->isAvailable()) {
            $io->error('AI suggestions are not enabled or not fully configured (ai.enabled, ai.baseUrl, ai.textModel).');

            return Command::FAILURE;
        }

        try {
            $context = $this->documentFactory->createContext($pageUid, $languageId);
        } catch (PageNotRenderableException $exception) {
            $io->error('The page could not be rendered: ' . $exception->getMessage());

            return Command::FAILURE;
        }

        $request = SuggestionRequest::fromContext($context);
        $io->text(sprintf('Page text: %d characters, language "%s"', mb_strlen($request->bodyText), $request->languageTag));

        if ((bool)$input->getOption('show-prompt')) {
            $io->section('System prompt');
            $io->text($this->promptFactory->getMetaDescriptionSystemPrompt($request, $this->configuration->getSiteDescription()));
            $io->section('User prompt');
            $io->text($this->promptFactory->getMetaDescriptionUserPrompt($request));
        }

        $started = microtime(true);

        try {
            $result = $this->suggestionProvider->suggestMetaDescriptions($request, useCache: false);
        } catch (AiRequestFailedException $exception) {
            $io->error($exception->getMessage());
            $this->printExchange($io, alwaysShow: true);

            return Command::FAILURE;
        }

        $io->text(sprintf('Answered in %.1f s by %s', microtime(true) - $started, $result->model));

        $io->section('Suggestions');
        foreach ($result->suggestions as $index => $suggestion) {
            $io->writeln(sprintf(
                '<info>%d.</info> %s <comment>(%d characters%s)</comment>',
                $index + 1,
                $suggestion->text,
                $suggestion->length,
                $suggestion->withinRecommendedLength ? '' : ', outside the recommended range',
            ));
        }

        if ((bool)$input->getOption('raw')) {
            $this->printExchange($io, alwaysShow: true);
        }

        return Command::SUCCESS;
    }

    /**
     * On failure the raw exchange is shown without being asked for: it is the
     * one thing that tells a thinking model's empty answer apart from a
     * gateway error or a wrong model name.
     */
    private function printExchange(SymfonyStyle $io, bool $alwaysShow): void
    {
        $exchange = $this->client->getLastExchange();
        if ($exchange === null || !$alwaysShow) {
            return;
        }

        $io->section('Request');
        $io->text('POST ' . $exchange['url']);
        $io->writeln((string)json_encode($this->shortenMessages($exchange['request']), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        $io->section(sprintf('Response (HTTP %d)', $exchange['status']));

        $decoded = json_decode($exchange['body'], true);
        $io->writeln(is_array($decoded)
            ? (string)json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : mb_substr($exchange['body'], 0, self::PREVIEW_LENGTH));
    }

    /**
     * The page text makes the request unreadable; the prompt is available in
     * full through --show-prompt.
     *
     * @param array<string, mixed> $request
     * @return array<string, mixed>
     */
    private function shortenMessages(array $request): array
    {
        if (!is_array($request['messages'] ?? null)) {
            return $request;
        }

        foreach ($request['messages'] as $index => $message) {
            if (is_array($message) && is_string($message['content'] ?? null) && mb_strlen($message['content']) > 200) {
                $request['messages'][$index]['content'] = mb_substr($message['content'], 0, 200)
                    . sprintf(' … (%d characters, see --show-prompt)', mb_strlen($message['content']));
            }
        }

        return $request;
    }
}
