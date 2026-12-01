<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Ai;

use Ahobitt\PageQuality\Check\Seo\MetaDescriptionCheck;
use Ahobitt\PageQuality\Model\SuggestionRequest;

/**
 * Builds the prompts. Kept separate from the transport so the wording can be
 * tuned against a test set of real pages without touching any plumbing.
 *
 * The prompt follows the language of the page, which the site configuration
 * already resolves. Asking for a German description on an English page - which
 * an earlier, hard coded version did - produces a suggestion no editor can use.
 */
final readonly class PromptFactory
{
    /**
     * Bump whenever the wording below changes, so cached answers from the old
     * prompt are not served for the new one.
     */
    public const META_DESCRIPTION_PROMPT_VERSION = 'metadesc-3';

    private const DEFAULT_LANGUAGE = 'de';

    /**
     * Language names in their own language, which models follow more reliably
     * than an ISO code.
     *
     * @var array<string, string>
     */
    private const LANGUAGE_NAMES = [
        'de' => 'Deutsch',
        'en' => 'English',
        'fr' => 'français',
        'es' => 'español',
        'it' => 'italiano',
        'pl' => 'polski',
        'cs' => 'čeština',
        'ru' => 'русский',
        'tr' => 'Türkçe',
        'zh' => '中文',
        'ar' => 'العربية',
    ];

    /**
     * @param string $siteDescription Who the website belongs to, from the
     *        extension configuration (ai.siteDescription). Empty means the
     *        prompt stays neutral.
     */
    public function getMetaDescriptionSystemPrompt(SuggestionRequest $request, string $siteDescription = ''): string
    {
        $language = $this->resolvePrimarySubtag($request->languageTag);
        $siteDescription = rtrim(trim($siteDescription), '.');

        return $language === 'de'
            ? $this->getGermanSystemPrompt($siteDescription)
            : $this->getEnglishSystemPrompt($this->getLanguageName($language), $siteDescription);
    }

    private function getGermanSystemPrompt(string $siteDescription): string
    {
        return implode(' ', array_filter([
            'Du schreibst Meta-Beschreibungen fuer die Seiten einer Website.',
            $siteDescription !== '' ? 'Zur Website: ' . $siteDescription . '.' : '',
            sprintf(
                'Jede Beschreibung ist zwischen %d und %d Zeichen lang, auf Deutsch, in ganzen Saetzen.',
                MetaDescriptionCheck::MIN_LENGTH,
                MetaDescriptionCheck::MAX_LENGTH,
            ),
            'Sie benennt konkret, worum es auf der Seite geht, und nennt den Gegenstand beim Namen,',
            'statt auf die Seite zu verweisen.',
            'Verboten sind: Anfuehrungszeichen, Ausrufezeichen, Emojis, Werbesprache,',
            'Floskeln wie "Erfahren Sie mehr" oder "Hier finden Sie",',
            'sowie Angaben, die nicht im gelieferten Text stehen.',
            'Antworte ausschliesslich mit JSON nach dem vorgegebenen Schema, ohne Vorrede und ohne Markdown.',
        ]));
    }

    private function getEnglishSystemPrompt(string $languageName, string $siteDescription): string
    {
        return implode(' ', array_filter([
            'You write meta descriptions for the pages of a website.',
            $siteDescription !== '' ? 'About the website: ' . $siteDescription . '.' : '',
            sprintf(
                'Write every description in %s, in complete sentences, between %d and %d characters long.',
                $languageName,
                MetaDescriptionCheck::MIN_LENGTH,
                MetaDescriptionCheck::MAX_LENGTH,
            ),
            'Name the subject of the page explicitly instead of referring to the page itself.',
            'Do not use quotation marks, exclamation marks, emoji or marketing language,',
            'do not write filler such as "Learn more" or "Here you will find",',
            'and state nothing that is not in the supplied text.',
            'Answer with JSON matching the given schema only, with no preamble and no markdown.',
        ]));
    }

    public function getMetaDescriptionUserPrompt(SuggestionRequest $request): string
    {
        $german = $this->resolvePrimarySubtag($request->languageTag) === 'de';

        $parts = [];
        $parts[] = ($german ? 'Seitentitel: ' : 'Page title: ') . $request->title;

        if ($request->headline !== '') {
            $parts[] = ($german ? 'Ueberschrift: ' : 'Headline: ') . $request->headline;
        }

        if ($request->headings !== []) {
            $parts[] = ($german ? 'Zwischenueberschriften: ' : 'Section headings: ')
                . implode(' | ', $request->headings);
        }

        if ($request->existingDescription !== '') {
            $parts[] = ($german
                ? 'Bisherige Beschreibung (soll verbessert werden): '
                : 'Current description (to be improved): ') . $request->existingDescription;
        }

        $parts[] = $german ? 'Seitentext:' : 'Page text:';
        $parts[] = $request->bodyText;
        $parts[] = $german
            ? 'Liefere genau drei unterschiedliche Vorschlaege.'
            : 'Return exactly three different suggestions.';

        return implode("\n\n", $parts);
    }

    /**
     * JSON schema the model output is constrained to, which removes the need to
     * parse free text. Returned bare: how it is wrapped depends on the API
     * dialect, and that is the client's business.
     *
     * @return array<string, mixed>
     */
    public function getMetaDescriptionSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'suggestions' => [
                    'type' => 'array',
                    'minItems' => 3,
                    'maxItems' => 3,
                    'items' => ['type' => 'string'],
                ],
            ],
            'required' => ['suggestions'],
            'additionalProperties' => false,
        ];
    }

    private function getLanguageName(string $primarySubtag): string
    {
        return self::LANGUAGE_NAMES[$primarySubtag] ?? $primarySubtag;
    }

    private function resolvePrimarySubtag(string $languageTag): string
    {
        $primary = strtolower(explode('-', trim($languageTag))[0]);

        return $primary === '' ? self::DEFAULT_LANGUAGE : $primary;
    }
}
