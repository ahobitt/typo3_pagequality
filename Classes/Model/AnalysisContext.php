<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Model;

/**
 * Everything a check may look at: the rendered document, the page record and
 * the URL the document came from.
 */
final readonly class AnalysisContext
{
    /**
     * @param array<string, mixed> $pageRecord The record in the requested language
     */
    public function __construct(
        public int $pageUid,
        public int $languageId,
        public array $pageRecord,
        public HtmlDocument $document,
        public string $url,
        /**
         * True when the page was only renderable through a preview token,
         * i.e. it is hidden, time restricted or access restricted.
         */
        public bool $renderedFromPreview = false,
        /**
         * Latest change across page record and content elements, not just
         * pages.tstamp.
         */
        public int $contentTimestamp = 0,
        /**
         * Language tag the site configuration declares for this language, e.g.
         * "de" or "en-GB". Empty when it could not be resolved.
         */
        public string $expectedLanguageTag = '',
        /**
         * Every HTTP request made to fetch the page: which kind, the status and
         * how long it took. The fetch is usually where the time goes; recording
         * it per request shows whether a slow analysis is a slow page.
         *
         * @var list<array{kind: string, status: int, ms: int}>
         */
        public array $fetchTimings = [],
    ) {}

    /**
     * The uid an editor has to open in order to change this page - the
     * translated record if there is one, the default record otherwise.
     */
    public function getEditablePageUid(): int
    {
        $uid = $this->pageRecord['uid'] ?? $this->pageUid;

        return is_numeric($uid) ? (int)$uid : $this->pageUid;
    }

    public function getPageField(string $field): string
    {
        $value = $this->pageRecord[$field] ?? '';

        return is_scalar($value) ? trim((string)$value) : '';
    }

    public function getPageTimestamp(): int
    {
        if ($this->contentTimestamp > 0) {
            return $this->contentTimestamp;
        }

        $value = $this->pageRecord['tstamp'] ?? 0;

        return is_numeric($value) ? (int)$value : 0;
    }
}
