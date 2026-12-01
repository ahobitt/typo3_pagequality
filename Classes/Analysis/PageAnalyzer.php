<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analysis;

use Ahobitt\PageQuality\Check\CheckInterface;
use Ahobitt\PageQuality\Enum\Severity;
use Ahobitt\PageQuality\Exception\PageNotRenderableException;
use Ahobitt\PageQuality\Model\AnalysisContext;
use Ahobitt\PageQuality\Model\CheckResult;
use Ahobitt\PageQuality\Model\PageReport;
use Ahobitt\PageQuality\Model\SearchSnippet;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;

/**
 * Runs every registered check against one page and aggregates the outcome.
 */
final class PageAnalyzer implements LoggerAwareInterface
{
    use LoggerAwareTrait;

    /**
     * @param iterable<CheckInterface> $checks
     */
    public function __construct(
        private readonly PageDocumentFactoryInterface $documentFactory,
        private readonly ScoreCalculator $scoreCalculator,
        private readonly iterable $checks,
    ) {}

    /**
     * @throws PageNotRenderableException
     */
    public function analyse(int $pageUid, int $languageId = 0): PageReport
    {
        $started = hrtime(true);
        $context = $this->documentFactory->createContext($pageUid, $languageId);

        return $this->analyseContext($context, (int)round((hrtime(true) - $started) / 1e6));
    }

    /**
     * Runs the checks against an already fetched document.
     *
     * Separate from analyse() so the error isolation below can be exercised
     * without a database or a frontend - the path that matters most here is
     * the one that only runs when something has already gone wrong.
     */
    /**
     * @param int $preparationMs Time spent building the context, fetch included
     */
    public function analyseContext(AnalysisContext $context, int $preparationMs = 0): PageReport
    {
        $checksStarted = hrtime(true);
        $results = [];
        foreach ($this->checks as $check) {
            try {
                $results[] = $check->run($context);
            } catch (\Throwable $exception) {
                // A broken check must never break the whole report.
                $this->logger?->warning('Page quality check failed', [
                    'check' => $check->getIdentifier(),
                    'page' => $context->pageUid,
                    'exception' => $exception,
                ]);

                $results[] = CheckResult::create(
                    $check->getIdentifier(),
                    $check->getDimension(),
                    Severity::Error,
                    'check.failed',
                );
            }
        }

        $results = $this->sortBySeverity($results);
        $checksMs = (int)round((hrtime(true) - $checksStarted) / 1e6);
        $fetchMs = array_sum(array_column($context->fetchTimings, 'ms'));

        return new PageReport(
            pageUid: $context->pageUid,
            languageId: $context->languageId,
            pageTimestamp: $context->getPageTimestamp(),
            results: $results,
            scores: $this->scoreCalculator->calculate($results),
            renderedFromPreview: $context->renderedFromPreview,
            snippet: SearchSnippet::fromContext($context),
            resolvedUrl: $context->url,
            canonicalUrl: $context->document->getLinkHref('canonical'),
            timings: [
                'requests' => $context->fetchTimings,
                'fetchMs' => $fetchMs,
                'checksMs' => $checksMs,
                'totalMs' => max($preparationMs, $fetchMs) + $checksMs,
            ],
        );
    }

    /**
     * Failures first, then problems - editors should not have to hunt for what
     * is broken, and a check that could not run at all is the most urgent
     * thing on the list.
     *
     * The order is derived from the enum rather than spelled out, so adding a
     * severity cannot leave a gap here again.
     *
     * @param list<CheckResult> $results
     * @return list<CheckResult>
     */
    private function sortBySeverity(array $results): array
    {
        usort(
            $results,
            static fn(CheckResult $a, CheckResult $b): int
                => [$a->severity->getSortOrder(), $a->checkIdentifier]
                <=> [$b->severity->getSortOrder(), $b->checkIdentifier],
        );

        return $results;
    }
}
