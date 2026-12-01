<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Command;

use Ahobitt\PageQuality\Ai\RateLimiter;
use Ahobitt\PageQuality\Analysis\PageAnalyzer;
use Ahobitt\PageQuality\Analysis\PageChangeTimestampService;
use Ahobitt\PageQuality\Analysis\PageLanguageResolver;
use Ahobitt\PageQuality\Analysis\PageTreeCollector;
use Ahobitt\PageQuality\Domain\Repository\AnalysisResultRepository;
use Ahobitt\PageQuality\Enum\Dimension;
use Ahobitt\PageQuality\Enum\Severity;
use Ahobitt\PageQuality\Exception\CommandFailedException;
use Ahobitt\PageQuality\Exception\PageNotRenderableException;
use Ahobitt\PageQuality\Model\PageReport;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Bulk analysis for the whole page tree.
 *
 * Run nightly via the scheduler so the central web team starts the day with a
 * current work list instead of having to click through pages one by one.
 */
final class AnalyzePagesCommand extends Command implements LoggerAwareInterface
{
    use LoggerAwareTrait;

    public function __construct(
        private readonly PageAnalyzer $analyzer,
        private readonly AnalysisResultRepository $repository,
        private readonly PageTreeCollector $pageTreeCollector,
        private readonly SiteFinder $siteFinder,
        private readonly PageChangeTimestampService $changeTimestampService,
        private readonly RateLimiter $rateLimiter,
        private readonly PageLanguageResolver $languageResolver,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('page', 'p', InputOption::VALUE_REQUIRED, 'Uid of the page to start from', '1')
            ->addOption('depth', 'd', InputOption::VALUE_REQUIRED, 'How many levels to descend', '4')
            ->addOption(
                'language',
                'l',
                InputOption::VALUE_REQUIRED,
                'Language uid to analyse, or "all" for every translated language of each page',
                'all',
            )
            // High enough for a university site. A lower default analysed 500 of
            // nearly 10,000 pages without saying so, leaving most pages without
            // a report.
            ->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Maximum number of pages', '20000')
            ->addOption(
                'only-stale',
                null,
                InputOption::VALUE_NONE,
                'Only page versions without a report, or changed since their report. For frequent runs.',
            )
            ->addOption('strict', null, InputOption::VALUE_NONE, 'Fail as soon as a single page cannot be analysed');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $startPage = (int)$input->getOption('page');
        $depth = (int)$input->getOption('depth');
        $limit = (int)$input->getOption('limit');

        $language = (string)$input->getOption('language');
        if ($language !== 'all' && !is_numeric($language)) {
            throw new CommandFailedException(sprintf(
                'The --language option takes a language uid or "all", got "%s".',
                $language,
            ), 1758400001);
        }

        // Checked before anything else: a start page outside every site makes
        // every single page fail, and in the scheduler that only surfaces as
        // "Task failed to execute successfully".
        try {
            $this->siteFinder->getSiteByPageId($startPage);
        } catch (SiteNotFoundException) {
            $message = sprintf(
                'Page %d belongs to no site configuration. Pass the uid of your site root with --page.',
                $startPage,
            );
            $this->logger?->error('pagequality:analyse: ' . $message);

            throw new CommandFailedException($message, 1758400002);
        }

        $pageUids = array_slice($this->pageTreeCollector->collect($startPage, $depth), 0, $limit);

        if ($pageUids === []) {
            $io->warning(sprintf('No pages found below page %d.', $startPage));

            return Command::SUCCESS;
        }

        // One entry per page and language version. A bilingual site whose
        // English pages are never analysed is exactly the blind spot this
        // command exists to close.
        $targets = $this->languageResolver->targetsFor($pageUids, $language);

        // For frequent scheduler runs: only what has no report or changed
        // since. Keeps reports fresh during the day, so editors find a current
        // one instead of waiting for an analysis.
        if ((bool)$input->getOption('only-stale')) {
            $total = count($targets);
            $targets = array_values(array_filter(
                $targets,
                fn(array $target): bool => $this->isStale($target[0], $target[1]),
            ));
            $io->text(sprintf('%d of %d page versions have no current report.', count($targets), $total));
        }

        $io->title(sprintf('Analysing %d page versions on %d pages', count($targets), count($pageUids)));
        $io->progressStart(count($targets));

        $failed = [];
        $rows = [];

        foreach ($targets as [$pageUid, $languageId]) {
            try {
                $report = $this->analyzer->analyse($pageUid, $languageId);
                $this->repository->save($report);

                $rows[] = [
                    $pageUid,
                    $languageId,
                    $this->formatScore($report, Dimension::Seo),
                    $this->formatScore($report, Dimension::Geo),
                    $this->formatScore($report, Dimension::Accessibility),
                    $report->countBySeverity(Severity::Problem),
                    $report->countBySeverity(Severity::Error),
                    $this->formatSeconds($report->timings['fetchMs'] ?? 0),
                    $this->formatSeconds($report->timings['totalMs'] ?? 0),
                ];
            } catch (PageNotRenderableException $exception) {
                $failed[] = sprintf('Page %d (language %d): %s', $pageUid, $languageId, $exception->getMessage());
            } catch (\Throwable $exception) {
                // Anything else - a database error while saving, a routing
                // exception nobody anticipated - concerns this one page. It
                // must not end the run for the thousands still to come.
                $failed[] = sprintf(
                    'Page %d (language %d): unexpected %s: %s',
                    $pageUid,
                    $languageId,
                    $exception::class,
                    $exception->getMessage(),
                );
                $this->logger?->error('pagequality:analyse: unexpected failure', [
                    'page' => $pageUid,
                    'language' => $languageId,
                    'exception' => $exception,
                ]);
            }

            $io->progressAdvance();
        }

        $io->progressFinish();

        // Housekeeping for the rate limit table, which has no other cleanup.
        $this->rateLimiter->removeExpiredWindows();

        $headers = ['Page', 'Lang', 'SEO', 'GEO', 'A11y', 'Problems', 'Failed', 'Fetch s', 'Total s'];

        usort($rows, static fn(array $a, array $b): int => $b[5] <=> $a[5]);
        $io->section('Page versions with the most problems');
        $io->table($headers, array_slice($rows, 0, 20));

        // The slowest pages, for whoever has to find out why the analysis
        // takes long: a slow fetch means a page that renders slowly.
        usort($rows, static fn(array $a, array $b): int => (float)$b[8] <=> (float)$a[8]);
        $io->section('Slowest page versions');
        $io->table($headers, array_slice($rows, 0, 5));

        if ($failed !== []) {
            $io->section('Pages that could not be analysed');
            $io->listing($failed);

            // The scheduler shows no command output, only "failed". The log is
            // where a scheduled run leaves its reasons.
            foreach (array_slice($failed, 0, 20) as $reason) {
                $this->logger?->warning('pagequality:analyse: ' . $reason);
            }
        }

        // A job in which every page failed - an unreachable frontend, a broken
        // site configuration - must not report success to the scheduler.
        if ($failed !== [] && $rows === []) {
            // Every page failing has a common cause, and the first reason
            // names it - so it goes into the message the scheduler shows.
            $message = sprintf(
                'No page could be analysed (%d attempted, start page %d). First reason: %s',
                count($failed),
                $startPage,
                $failed[0],
            );
            $this->logger?->error('pagequality:analyse: ' . $message);

            throw new CommandFailedException($message, 1758400003);
        }

        if ($failed !== [] && (bool)$input->getOption('strict')) {
            $message = sprintf(
                '%d of %d page version(s) could not be analysed (--strict). First reason: %s',
                count($failed),
                count($failed) + count($rows),
                $failed[0],
            );
            $this->logger?->error('pagequality:analyse: ' . $message);

            throw new CommandFailedException($message, 1758400004);
        }

        return Command::SUCCESS;
    }

    /**
     * A dimension containing a check that failed technically prints no number.
     * The backend already refuses to show one; the console must not contradict
     * it by reporting a perfect score for a broken area.
     */
    private function formatScore(PageReport $report, Dimension $dimension): string
    {
        return $report->isDimensionReliable($dimension)
            ? (string)$report->getScore($dimension)
            : 'n/a';
    }

    private function isStale(int $pageUid, int $languageId): bool
    {
        $record = $this->repository->findByPage($pageUid, $languageId);

        return $record === null
            || (int)($record['page_tstamp'] ?? 0) < $this->changeTimestampService->resolve($pageUid, $languageId);
    }

    private function formatSeconds(mixed $milliseconds): string
    {
        return number_format(((int)$milliseconds) / 1000, 1);
    }
}
