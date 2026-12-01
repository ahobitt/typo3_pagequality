<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Command;

use Ahobitt\PageQuality\Analysis\PageLanguageResolver;
use Ahobitt\PageQuality\Analysis\PageTreeCollector;
use Ahobitt\PageQuality\Analytics\Matomo\MatomoProvider;
use Ahobitt\PageQuality\Analytics\PageMetricsService;
use Ahobitt\PageQuality\Exception\CommandFailedException;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Fetches page metrics from the analytics services and stores them.
 *
 * Kept apart from pagequality:analyse on purpose. The analysis renders pages
 * on the own server; this job talks to external services with their own
 * outages, quotas and credentials. Separate jobs can run on separate
 * schedules, and a Google outage does not hold up the quality reports.
 *
 * Never stops at the first failure: a provider that fails is reported and
 * marked, the others are stored.
 */
final class UpdateMetricsCommand extends Command implements LoggerAwareInterface
{
    use LoggerAwareTrait;

    private const PROVIDERS = [MatomoProvider::IDENTIFIER, 'search-console'];

    public function __construct(
        private readonly PageMetricsService $metricsService,
        private readonly PageTreeCollector $pageTreeCollector,
        private readonly PageLanguageResolver $languageResolver,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('page', 'p', InputOption::VALUE_REQUIRED, 'Uid of the page to start from', '1')
            ->addOption('depth', 'd', InputOption::VALUE_REQUIRED, 'How many levels to descend', '4')
            ->addOption('language', 'l', InputOption::VALUE_REQUIRED, 'Language uid, or "all"', 'all')
            ->addOption('provider', null, InputOption::VALUE_REQUIRED, 'all, ' . implode(', ', self::PROVIDERS), 'all')
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Maximum number of pages', '20000')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Fetch again even if the period is already complete');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $language = (string)$input->getOption('language');
        if ($language !== 'all' && !is_numeric($language)) {
            throw new CommandFailedException(sprintf(
                'The --language option takes a language uid or "all", got "%s".',
                $language,
            ), 1758400012);
        }

        $provider = (string)$input->getOption('provider');
        if ($provider !== 'all' && !in_array($provider, self::PROVIDERS, true)) {
            throw new CommandFailedException(sprintf(
                'Unknown provider "%s". Use all, %s.',
                $provider,
                implode(', ', self::PROVIDERS),
            ), 1758400013);
        }

        $pageUids = array_slice(
            $this->pageTreeCollector->collect((int)$input->getOption('page'), (int)$input->getOption('depth')),
            0,
            (int)$input->getOption('limit'),
        );
        $targets = $this->languageResolver->targetsFor($pageUids, $language);

        $io->title(sprintf('Updating metrics for %d page versions on %d pages', count($targets), count($pageUids)));
        $io->text('Asking the analytics services - one request per provider and period, not per page …');

        $summary = $this->metricsService->update(
            $targets,
            $provider === 'all' ? null : [$provider],
            (bool)$input->getOption('force'),
        );

        if ($summary->period === null) {
            $io->warning('Analytics is switched off (analytics.enabled). Nothing to do.');

            return Command::SUCCESS;
        }

        $io->text(sprintf(
            'Period %s to %s (compared with the %d days before).',
            $summary->period->getStart(),
            $summary->period->getEnd(),
            $summary->period->getDays(),
        ));

        if ($summary->statusCounts !== []) {
            $rows = [];
            foreach ($summary->statusCounts as $identifier => $counts) {
                $rows[] = [
                    $identifier,
                    $counts['ok'] ?? 0,
                    $counts['no_data'] ?? 0,
                    $counts['not_returned'] ?? 0,
                    $counts['error'] ?? 0,
                    $counts['disabled'] ?? 0,
                ];
            }
            // Every status gets a column: pages that vanish from the sum make
            // a large property look smaller than it is.
            $io->table(['Provider', 'With data', 'No data', 'Not returned', 'Failed', 'Disabled'], $rows);
        }

        $io->text(sprintf('Stored: %d, already complete and skipped: %d', $summary->saved, $summary->skipped));

        if ($summary->errors !== []) {
            $io->section('Provider errors');
            $io->listing($summary->errors);

            foreach ($summary->errors as $error) {
                $this->logger?->warning('pagequality:metrics: ' . $error);
            }
        }

        if ($summary->unresolved !== []) {
            $io->section('Pages without an address');
            $io->listing(array_slice($summary->unresolved, 0, 20));
        }

        [$removed, $cutOff] = $this->metricsService->prune();
        if ($cutOff !== '') {
            $io->text(sprintf('History: removed %d row(s) of periods ending before %s.', $removed, $cutOff));
        }

        if ($summary->hasOnlyFailures()) {
            $message = 'Every active provider failed for every page. '
                . ($summary->errors !== [] ? 'First reason: ' . $summary->errors[0] : 'Check the configuration.');
            $this->logger?->error('pagequality:metrics: ' . $message);

            throw new CommandFailedException($message, 1758400011);
        }

        return Command::SUCCESS;
    }
}
