<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Model;

/**
 * The context handed to the language model. Deliberately not the full HTML:
 * shorter prompts produce better descriptions and keep load off the shared GPU.
 */
final readonly class SuggestionRequest
{
    public const MAX_BODY_LENGTH = 1500;

    /**
     * @param list<string> $headings
     */
    public function __construct(
        public int $pageUid,
        public int $languageId,
        public string $title,
        public string $headline,
        public array $headings,
        public string $bodyText,
        public string $existingDescription = '',
        /**
         * Language tag of the page, so the model is asked for a description in
         * the language the page is actually written in.
         */
        public string $languageTag = 'de',
    ) {}

    public static function fromContext(AnalysisContext $context): self
    {
        $headings = [];
        foreach ($context->document->getHeadings() as $heading) {
            if ($heading['level'] >= 2 && $heading['text'] !== '') {
                $headings[] = $heading['text'];
            }
        }

        $firstLevelHeading = '';
        foreach ($context->document->getHeadings() as $heading) {
            if ($heading['level'] === 1) {
                $firstLevelHeading = $heading['text'];
                break;
            }
        }

        return new self(
            pageUid: $context->pageUid,
            languageId: $context->languageId,
            title: $context->document->getTitle(),
            headline: $firstLevelHeading,
            headings: array_slice($headings, 0, 10),
            bodyText: mb_substr($context->document->getMainTextContent(), 0, self::MAX_BODY_LENGTH),
            existingDescription: $context->document->getMetaContent('description'),
            languageTag: $context->expectedLanguageTag !== '' ? $context->expectedLanguageTag : 'de',
        );
    }

    /**
     * Fingerprint of everything the prompt is built from.
     *
     * The existing description belongs in here because the prompt asks the
     * model to improve it - leaving it out meant an editor who changed only
     * that field kept getting the old suggestions for an hour.
     */
    public function getContentFingerprint(): string
    {
        return sha1(implode('|', [
            $this->title,
            $this->headline,
            implode(',', $this->headings),
            $this->bodyText,
            $this->existingDescription,
            $this->languageTag,
        ]));
    }
}
