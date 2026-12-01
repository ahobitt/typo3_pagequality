<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Model;

/**
 * A thin, read-only wrapper around the rendered frontend markup of a page.
 *
 * Checks inspect the HTML that is actually delivered to visitors and crawlers,
 * not the editorial source. That is the only way to catch output produced by
 * other extensions, by TypoScript or by the page template.
 */
final class HtmlDocument
{
    private const CONTENT_NOISE = '//script | //style | //noscript | //nav | //header | //footer | //aside | //form';
    private const INVISIBLE_ONLY = '//script | //style | //noscript';

    /**
     * Block level elements whose boundaries have to survive as a word break.
     * Without this, minified markup turns "<p>Frist: 15.10.2026</p><p>Kontakt"
     * into one unbroken string and the date becomes unfindable.
     */
    private const BLOCK_ELEMENTS = '//p | //div | //br | //li | //tr | //td | //th | //dt | //dd'
        . ' | //h1 | //h2 | //h3 | //h4 | //h5 | //h6'
        . ' | //section | //article | //aside | //header | //footer | //main | //nav'
        . ' | //blockquote | //figcaption | //caption | //table | //ul | //ol';

    private \DOMXPath $xPath;

    private function __construct(private readonly \DOMDocument $document)
    {
        $this->xPath = new \DOMXPath($this->document);
    }

    public static function fromHtml(string $html): self
    {
        $document = new \DOMDocument('1.0', 'UTF-8');

        $previousState = libxml_use_internal_errors(true);
        // The XML declaration forces libxml to treat the input as UTF-8 even
        // when the markup carries no usable charset information.
        $document->loadHTML(
            '<?xml encoding="UTF-8">' . $html,
            LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET,
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previousState);

        return new self($document);
    }

    /**
     * @return list<\DOMElement>
     */
    public function query(string $expression, ?\DOMNode $contextNode = null): array
    {
        $nodeList = $this->xPath->query($expression, $contextNode);
        if ($nodeList === false) {
            return [];
        }

        $elements = [];
        foreach ($nodeList as $node) {
            if ($node instanceof \DOMElement) {
                $elements[] = $node;
            }
        }

        return $elements;
    }

    public function queryFirst(string $expression, ?\DOMNode $contextNode = null): ?\DOMElement
    {
        return $this->query($expression, $contextNode)[0] ?? null;
    }

    public function getTitle(): string
    {
        return self::normaliseWhitespace($this->queryFirst('//head/title')->textContent ?? '');
    }

    public function getMetaContent(string $name): string
    {
        $element = $this->queryFirst(sprintf('//meta[translate(@name, "ABCDEFGHIJKLMNOPQRSTUVWXYZ", "abcdefghijklmnopqrstuvwxyz")="%s"]', strtolower($name)));

        return self::normaliseWhitespace($element?->getAttribute('content') ?? '');
    }

    /**
     * Open Graph and similar metadata use "property", not "name".
     */
    public function getMetaProperty(string $property): string
    {
        $element = $this->queryFirst(sprintf('//meta[@property="%s"]', $property));

        return self::normaliseWhitespace($element?->getAttribute('content') ?? '');
    }

    public function getLinkHref(string $relation): string
    {
        $element = $this->queryFirst(sprintf('//link[@rel="%s"]', $relation));

        return trim($element?->getAttribute('href') ?? '');
    }

    public function getDocumentLanguage(): string
    {
        return trim($this->queryFirst('//html')?->getAttribute('lang') ?? '');
    }

    /**
     * @return list<array{level: int, text: string}>
     */
    public function getHeadings(): array
    {
        $headings = [];
        foreach ($this->query('//body//h1 | //body//h2 | //body//h3 | //body//h4 | //body//h5 | //body//h6') as $element) {
            $level = (int)substr($element->nodeName, 1);
            $headings[] = [
                'level' => $level,
                'text' => self::normaliseWhitespace($element->textContent),
            ];
        }

        return $headings;
    }

    /**
     * Best guess at the editorial content area, falling back to the body.
     */
    public function getMainElement(): ?\DOMElement
    {
        return $this->queryFirst('//main')
            ?? $this->queryFirst('//*[@role="main"]')
            ?? $this->queryFirst('//body');
    }

    /**
     * Plain text of the content area with navigation, scripts and chrome removed.
     */
    public function getMainTextContent(): string
    {
        $main = $this->getMainElement();
        if ($main === null) {
            return '';
        }

        return self::normaliseWhitespace($this->extractText($main, self::CONTENT_NOISE));
    }

    /**
     * Text of a subtree with the given elements removed. Works on a copy so the
     * document stays intact for other checks.
     */
    private function extractText(\DOMElement $element, string $removeExpression): string
    {
        $fragment = new \DOMDocument('1.0', 'UTF-8');
        $fragment->appendChild($fragment->importNode($element, true));

        $fragmentXPath = new \DOMXPath($fragment);

        $noise = $fragmentXPath->query($removeExpression);
        if ($noise !== false) {
            foreach (iterator_to_array($noise) as $node) {
                if ($node instanceof \DOMElement) {
                    $node->parentNode?->removeChild($node);
                }
            }
        }

        $blocks = $fragmentXPath->query(self::BLOCK_ELEMENTS);
        if ($blocks !== false) {
            foreach (iterator_to_array($blocks) as $node) {
                if (!$node instanceof \DOMElement) {
                    continue;
                }
                $node->parentNode?->insertBefore($fragment->createTextNode(' '), $node);
                $node->appendChild($fragment->createTextNode(' '));
            }
        }

        return $fragment->textContent;
    }

    /**
     * Everything a human reader can actually read, including info boxes and
     * side areas. Wider than getMainTextContent() on purpose: a date shown in
     * a sidebar is still shown.
     */
    public function getVisibleTextContent(): string
    {
        $body = $this->queryFirst('//body');
        if ($body === null) {
            return '';
        }

        return self::normaliseWhitespace($this->extractText($body, self::INVISIBLE_ONLY));
    }

    /**
     * Text of the first paragraph of the content area. Used to judge whether a
     * page answers its own headline right away - the single most useful signal
     * both for snippet quality and for generative engines quoting the page.
     */
    public function getIntroductionText(): string
    {
        $main = $this->getMainElement();
        if ($main === null) {
            return '';
        }

        foreach ($this->query('.//p', $main) as $paragraph) {
            $text = self::normaliseWhitespace($paragraph->textContent);
            if (mb_strlen($text) >= 20) {
                return $text;
            }
        }

        return '';
    }

    /**
     * The running text of the content area, block by block.
     *
     * Headings are excluded on purpose: they carry no terminal punctuation, so
     * feeding them into a sentence based analysis glues them onto the sentence
     * that follows and inflates its length. They are also not what
     * readability measures - running prose is.
     *
     * @return list<string>
     */
    public function getProseBlocks(): array
    {
        $main = $this->getMainElement();
        if ($main === null) {
            return [];
        }

        $blocks = [];
        foreach ($this->query('.//p | .//li[not(p)] | .//dd[not(p)]', $main) as $element) {
            $text = self::normaliseWhitespace($element->textContent);
            if ($text !== '') {
                $blocks[] = $text;
            }
        }

        return $blocks;
    }

    /**
     * Decoded JSON-LD blocks. Invalid JSON is skipped silently; a dedicated
     * check reports it.
     *
     * @return list<array<string, mixed>>
     */
    public function getJsonLdBlocks(): array
    {
        $blocks = [];
        foreach ($this->query('//script[@type="application/ld+json"]') as $element) {
            $decoded = json_decode($element->textContent, true);
            if (is_array($decoded)) {
                /** @var array<string, mixed> $decoded */
                $blocks[] = $decoded;
            }
        }

        return $blocks;
    }

    public function countJsonLdScripts(): int
    {
        return count($this->query('//script[@type="application/ld+json"]'));
    }

    /**
     * @return list<\DOMElement>
     */
    public function getContentLinks(): array
    {
        $main = $this->getMainElement();
        if ($main === null) {
            return [];
        }

        return $this->query('.//a[@href]', $main);
    }

    /**
     * @return list<\DOMElement>
     */
    public function getContentImages(): array
    {
        $main = $this->getMainElement();
        if ($main === null) {
            return [];
        }

        return $this->query('.//img', $main);
    }

    public static function normaliseWhitespace(string $value): string
    {
        return trim((string)preg_replace('/\s+/u', ' ', $value));
    }
}
