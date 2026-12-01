<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Check\Seo;

use Ahobitt\PageQuality\Check\CheckInterface;
use Ahobitt\PageQuality\Enum\Dimension;
use Ahobitt\PageQuality\Enum\Severity;
use Ahobitt\PageQuality\Model\AnalysisContext;
use Ahobitt\PageQuality\Model\CheckResult;
use Ahobitt\PageQuality\Model\EditTarget;

/**
 * The document title is the strongest on-page signal and the headline of every
 * search result. Overlong titles are truncated, very short ones waste the slot.
 */
final readonly class PageTitleCheck implements CheckInterface
{
    private const MIN_LENGTH = 25;
    private const MAX_LENGTH = 65;

    public function getIdentifier(): string
    {
        return 'seo.pageTitle';
    }

    public function getDimension(): Dimension
    {
        return Dimension::Seo;
    }

    public function run(AnalysisContext $context): CheckResult
    {
        $title = $context->document->getTitle();
        $length = mb_strlen($title);
        // Both fields: when an SEO title is set, it is what gets rendered, and
        // editing only the page title would change nothing visible.
        $target = EditTarget::pageProperties($context->getEditablePageUid(), 'title,seo_title');

        if ($title === '') {
            return $this->result(Severity::Problem, 'missing', [], $target);
        }

        if ($length < self::MIN_LENGTH) {
            return $this->result(Severity::Notice, 'tooShort', [(string)$length, (string)self::MIN_LENGTH], $target);
        }

        if ($length > self::MAX_LENGTH) {
            return $this->result(Severity::Notice, 'tooLong', [(string)$length, (string)self::MAX_LENGTH], $target);
        }

        return $this->result(Severity::Ok, 'ok', [(string)$length]);
    }

    /**
     * @param list<string> $arguments
     */
    private function result(Severity $severity, string $state, array $arguments = [], ?EditTarget $target = null): CheckResult
    {
        return CheckResult::create(
            $this->getIdentifier(),
            $this->getDimension(),
            $severity,
            'check.' . $this->getIdentifier() . '.' . $state,
            $arguments,
            $target,
            weight: 3,
        );
    }
}
