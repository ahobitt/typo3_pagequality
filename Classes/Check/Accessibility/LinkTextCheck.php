<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Check\Accessibility;

use Ahobitt\PageQuality\Check\CheckInterface;
use Ahobitt\PageQuality\Enum\Dimension;
use Ahobitt\PageQuality\Enum\Severity;
use Ahobitt\PageQuality\Model\AnalysisContext;
use Ahobitt\PageQuality\Model\CheckResult;
use Ahobitt\PageQuality\Model\HtmlDocument;

/**
 * Screen readers can list all links of a page out of context. "Hier" and
 * "mehr" are useless in such a list (WCAG 2.4.4), and an empty link text is
 * unusable altogether.
 */
final readonly class LinkTextCheck implements CheckInterface
{
    /**
     * @var list<string>
     */
    private const GENERIC_TEXTS = [
        'hier',
        'hier klicken',
        'klicken sie hier',
        'mehr',
        'mehr erfahren',
        'weiterlesen',
        'weitere informationen',
        'weiter',
        'link',
        'download',
        'pdf',
        'mehr dazu',
        'read more',
        'click here',
        'more',
    ];

    public function getIdentifier(): string
    {
        return 'a11y.linkText';
    }

    public function getDimension(): Dimension
    {
        return Dimension::Accessibility;
    }

    public function run(AnalysisContext $context): CheckResult
    {
        $links = $context->document->getContentLinks();

        if ($links === []) {
            return $this->result(Severity::NotApplicable, 'notApplicable');
        }

        $generic = [];
        $empty = 0;

        foreach ($links as $link) {
            $text = HtmlDocument::normaliseWhitespace($link->textContent);

            if ($text === '') {
                // An image-only link is fine as long as the image carries a text
                // alternative, and an aria-label replaces the text entirely.
                if ($this->hasTextAlternative($link)) {
                    continue;
                }
                ++$empty;
                continue;
            }

            if (in_array(mb_strtolower(rtrim($text, ' .:!?')), self::GENERIC_TEXTS, true)) {
                $generic[] = $text;
            }
        }

        if ($empty > 0) {
            return $this->result(Severity::Problem, 'empty', [(string)$empty]);
        }

        if ($generic !== []) {
            return $this->result(Severity::Problem, 'generic', [
                (string)count($generic),
                implode(', ', array_slice(array_unique($generic), 0, 5)),
            ]);
        }

        return $this->result(Severity::Ok, 'ok', [(string)count($links)]);
    }

    private function hasTextAlternative(\DOMElement $link): bool
    {
        if (trim($link->getAttribute('aria-label')) !== '' || trim($link->getAttribute('title')) !== '') {
            return true;
        }

        foreach ($link->getElementsByTagName('img') as $image) {
            if ($image instanceof \DOMElement && trim($image->getAttribute('alt')) !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<string> $arguments
     */
    private function result(Severity $severity, string $state, array $arguments = []): CheckResult
    {
        return CheckResult::create(
            $this->getIdentifier(),
            $this->getDimension(),
            $severity,
            'check.' . $this->getIdentifier() . '.' . $state,
            $arguments,
            weight: 2,
        );
    }
}
