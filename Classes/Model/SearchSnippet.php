<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Model;

/**
 * What a search result for this page would show.
 *
 * Taken from the rendered page, not from the page record: templates commonly
 * append the site name to the title, and EXT:seo lets the SEO title override
 * the page title. A preview built from the fields would show a title no search
 * engine ever displays.
 *
 * Stored with the report, because the panel shows stored reports and must not
 * render the page on every page module load.
 */
final readonly class SearchSnippet
{
    /**
     * Roughly what a search engine lifts from the page when no description is
     * given. The preview clamps it visually anyway; this only keeps the stored
     * value small.
     */
    private const FALLBACK_LENGTH = 320;

    public function __construct(
        public string $title,
        public string $description,
        public string $url,
        public string $siteName,
        public string $fallbackDescription,
    ) {}

    public static function fromContext(AnalysisContext $context): self
    {
        $document = $context->document;
        $host = (string)parse_url($context->url, PHP_URL_HOST);

        $siteName = $document->getMetaProperty('og:site_name');

        return new self(
            title: $document->getTitle(),
            description: $document->getMetaContent('description'),
            url: $context->url,
            siteName: $siteName !== '' ? $siteName : $host,
            fallbackDescription: mb_substr($document->getIntroductionText(), 0, self::FALLBACK_LENGTH),
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): ?self
    {
        $url = is_string($data['url'] ?? null) ? $data['url'] : '';
        if ($url === '') {
            return null;
        }

        $string = static fn(string $key): string => is_string($data[$key] ?? null) ? $data[$key] : '';

        return new self(
            title: $string('title'),
            description: $string('description'),
            url: $url,
            siteName: $string('siteName'),
            fallbackDescription: $string('fallbackDescription'),
        );
    }

    /**
     * @return array{title: string, description: string, url: string, siteName: string, fallbackDescription: string}
     */
    public function toArray(): array
    {
        return [
            'title' => $this->title,
            'description' => $this->description,
            'url' => $this->url,
            'siteName' => $this->siteName,
            'fallbackDescription' => $this->fallbackDescription,
        ];
    }

    public function hasDescription(): bool
    {
        return $this->description !== '';
    }

    /**
     * The breadcrumb form search engines show instead of the raw address:
     * "www.uni-erfurt.de › studium › lehramt".
     */
    public function getDisplayUrl(): string
    {
        $parts = parse_url($this->url);
        if ($parts === false) {
            return $this->url;
        }

        $segments = array_values(array_filter(
            array_map('rawurldecode', explode('/', trim($parts['path'] ?? '', '/'))),
            static fn(string $segment): bool => $segment !== '',
        ));

        return implode(' › ', [$parts['host'] ?? '', ...$segments]);
    }
}
