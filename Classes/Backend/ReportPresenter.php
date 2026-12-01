<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Backend;

use Ahobitt\PageQuality\Enum\Dimension;
use Ahobitt\PageQuality\Enum\Severity;
use Ahobitt\PageQuality\Model\CheckResult;
use Ahobitt\PageQuality\Model\PageReport;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;

/**
 * Turns a report into something a template or a JSON client can render:
 * translation keys resolved to full LLL references, severities to CSS classes,
 * and - the part that actually matters to editors - edit targets to links.
 */
final readonly class ReportPresenter
{
    private const LANGUAGE_FILE = 'LLL:EXT:ue_pagequality/Resources/Private/Language/locallang.xlf:';

    private const MAXIMUM_TOP_FINDINGS = 4;

    /**
     * Prefix marking an argument as a list of places to be translated, rather
     * than a literal value. Checks store translation keys, never text, so a
     * report reads correctly in whatever language the editor's backend uses.
     */
    private const PLACES_ARGUMENT = 'places:';

    public function __construct(
        private UriBuilder $uriBuilder,
        private LanguageServiceFactory $languageServiceFactory,
        private BackendUserProvider $backendUserProvider,
    ) {}

    /**
     * @return array{
     *     pageUid: int,
     *     languageId: int,
     *     topFindings: list<array<string, mixed>>,
     *     scores: array<string, int>,
     *     renderedFromPreview: bool,
     *     problemCount: int,
     *     noticeCount: int,
     *     dimensions: list<array<string, mixed>>
     * }
     */
    public function present(PageReport $report, string $returnUrl = ''): array
    {
        $dimensions = [];
        foreach (Dimension::cases() as $dimension) {
            $dimensions[] = [
                'identifier' => $dimension->value,
                'labelKey' => $dimension->getLabelKey(),
                'score' => $report->getScore($dimension),
                'reliable' => $report->isDimensionReliable($dimension),
                'scoreClass' => $this->getScoreClass($report->getScore($dimension)),
                'statusKey' => self::LANGUAGE_FILE . 'status.' . $this->getScoreClass($report->getScore($dimension)),
                'results' => array_map(
                    fn(CheckResult $result): array => $this->presentResult($result, $returnUrl),
                    $report->getResultsForDimension($dimension),
                ),
            ];
        }

        // Notices belong here too: a page with four notices and no problem
        // would otherwise be summarised as "nothing to do", which is exactly
        // the opposite of what the panel is for. The results arrive sorted by
        // severity, so slicing keeps failures first, then problems, then
        // notices.
        $topFindings = [];
        foreach ($report->results as $result) {
            if (in_array($result->severity, [Severity::Error, Severity::Problem, Severity::Notice], true)) {
                $topFindings[] = $this->presentResult($result, $returnUrl);
            }
        }

        return [
            'topFindings' => array_slice($topFindings, 0, self::MAXIMUM_TOP_FINDINGS),
            'pageUid' => $report->pageUid,
            'languageId' => $report->languageId,
            'scores' => $report->scores,
            'renderedFromPreview' => $report->renderedFromPreview,
            'timings' => $this->presentTimings($report->timings),
            'snippet' => $report->snippet === null ? null : [
                'siteName' => $report->snippet->siteName,
                'displayUrl' => $report->snippet->getDisplayUrl(),
                'title' => $report->snippet->title,
                'description' => $report->snippet->description,
                'hasDescription' => $report->snippet->hasDescription(),
                'fallbackDescription' => $report->snippet->fallbackDescription,
                'initial' => mb_strtoupper(mb_substr($report->snippet->siteName, 0, 1)),
            ],
            'errorCount' => $report->countBySeverity(Severity::Error),
            'problemCount' => $report->countBySeverity(Severity::Problem),
            'noticeCount' => $report->countBySeverity(Severity::Notice),
            'dimensions' => $dimensions,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentResult(CheckResult $result, string $returnUrl): array
    {
        return [
            'identifier' => $result->checkIdentifier,
            'severity' => $result->severity->value,
            'severityClass' => $result->severity->getSeverityClass(),
            'titleKey' => self::LANGUAGE_FILE . 'check.' . $result->checkIdentifier . '.title',
            'messageKey' => self::LANGUAGE_FILE . $result->messageKey,
            'helpKey' => self::LANGUAGE_FILE . 'check.' . $result->checkIdentifier . '.help',
            'arguments' => $this->resolveArguments($result->messageArguments),
            'editUri' => $this->buildEditUri($result, $returnUrl),
        ];
    }

    /**
     * Seconds with one decimal, the fetch split by request. Shown so that a
     * slow analysis can be told apart from a slow page: if fetching takes 28
     * of 28.4 seconds, it is the page that renders slowly.
     *
     * @param array<string, mixed> $timings
     * @return array<string, mixed>|null
     */
    private function presentTimings(array $timings): ?array
    {
        if (!isset($timings['totalMs'])) {
            return null;
        }

        $seconds = static fn(mixed $ms): string => number_format(((int)$ms) / 1000, 1, ',', '.');
        $requests = is_array($timings['requests'] ?? null) ? $timings['requests'] : [];

        return [
            'total' => $seconds($timings['totalMs']),
            'fetch' => $seconds($timings['fetchMs'] ?? 0),
            'checks' => $seconds($timings['checksMs'] ?? 0),
            'requestCount' => count($requests),
            'requests' => array_map(
                static fn(array $request): array => [
                    'kind' => (string)($request['kind'] ?? ''),
                    'status' => (int)($request['status'] ?? 0),
                    'seconds' => $seconds($request['ms'] ?? 0),
                ],
                array_values(array_filter($requests, 'is_array')),
            ),
        ];
    }

    /**
     * @param list<string> $arguments
     * @return list<string>
     */
    private function resolveArguments(array $arguments): array
    {
        return array_map(
            fn(string $argument): string => str_starts_with($argument, self::PLACES_ARGUMENT)
                ? $this->translatePlaces(substr($argument, strlen(self::PLACES_ARGUMENT)))
                : $argument,
            $arguments,
        );
    }

    private function translatePlaces(string $places): string
    {
        $languageService = $this->languageServiceFactory->createFromUserPreferences(
            $this->backendUserProvider->resolve(),
        );

        $labels = [];
        foreach (array_filter(explode(',', $places)) as $place) {
            $label = $languageService->sL(self::LANGUAGE_FILE . 'place.' . $place);
            $labels[] = $label !== '' ? $label : $place;
        }

        return implode(', ', $labels);
    }

    /**
     * Opens the record with only the fields the finding is about.
     *
     * TYPO3 has no URL parameter that selects a tab, and a tab would still
     * leave the editor searching among its fields. columnsOnly shows just the
     * relevant ones - the meta description for a missing description, both
     * page title and SEO title for a title finding. Since v13 it is passed as
     * an array per table; the old comma separated string no longer works.
     */
    private function buildEditUri(CheckResult $result, string $returnUrl): ?string
    {
        if ($result->editTarget === null) {
            return null;
        }

        $table = $result->editTarget->table;

        $parameters = [
            'edit' => [
                $table => [
                    $result->editTarget->uid => 'edit',
                ],
            ],
        ];

        $fields = array_values(array_filter(
            array_map('trim', explode(',', (string)$result->editTarget->field)),
            static fn(string $field): bool => $field !== '',
        ));

        if ($fields !== []) {
            $parameters['columnsOnly'] = [$table => $fields];
        }

        if ($returnUrl !== '') {
            $parameters['returnUrl'] = $returnUrl;
        }

        return (string)$this->uriBuilder->buildUriFromRoute('record_edit', $parameters);
    }

    /**
     * The traffic light. The colour is never the only carrier - every place
     * that renders it also prints the status in words, because a tool that
     * measures accessibility has no business failing WCAG 1.4.1 itself.
     *
     * The green threshold is deliberately high. With the weights of the
     * accessibility checks, a single image without alt text or a single
     * skipped heading level lands at 79. A lower threshold would show that page
     * green - telling the editor there is nothing to do while a screen reader
     * user hits a wall.
     */
    private function getScoreClass(int $score): string
    {
        return match (true) {
            $score >= 90 => 'success',
            $score >= 70 => 'warning',
            default => 'danger',
        };
    }
}
