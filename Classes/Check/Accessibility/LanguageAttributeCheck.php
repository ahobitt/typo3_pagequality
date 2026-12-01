<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Check\Accessibility;

use Ahobitt\PageQuality\Check\CheckInterface;
use Ahobitt\PageQuality\Enum\Dimension;
use Ahobitt\PageQuality\Enum\Severity;
use Ahobitt\PageQuality\Model\AnalysisContext;
use Ahobitt\PageQuality\Model\CheckResult;

/**
 * Without a language attribute a screen reader reads German text with an
 * English voice (WCAG 3.1.1).
 *
 * The declared language is compared with the one the site configuration
 * promises for this page, not merely checked for syntax. That is what catches
 * the common case on a bilingual site: an English translation still carrying
 * lang="de" because the page template was never switched over.
 */
final readonly class LanguageAttributeCheck implements CheckInterface
{
    public function getIdentifier(): string
    {
        return 'a11y.languageAttribute';
    }

    public function getDimension(): Dimension
    {
        return Dimension::Accessibility;
    }

    public function run(AnalysisContext $context): CheckResult
    {
        $declared = $context->document->getDocumentLanguage();

        if ($declared === '') {
            return $this->result(Severity::Problem, 'missing');
        }

        if (preg_match('/^[a-z]{2,3}(-[A-Za-z0-9]{2,8})*$/i', $declared) !== 1) {
            return $this->result(Severity::Problem, 'invalid', [$declared]);
        }

        $expected = $context->expectedLanguageTag;

        if ($expected === '') {
            // No site language to compare against - syntax is all that can be
            // said here, and saying more would be guessing.
            return $this->result(Severity::Ok, 'ok', [$declared]);
        }

        if (!$this->matchesPrimarySubtag($declared, $expected)) {
            return $this->result(Severity::Problem, 'mismatch', [$declared, $expected]);
        }

        return $this->result(Severity::Ok, 'ok', [$declared]);
    }

    /**
     * Regional variants are treated as equivalent: "de" and "de-DE" describe
     * the same language, and insisting on the exact tag would flag correct
     * pages.
     */
    private function matchesPrimarySubtag(string $declared, string $expected): bool
    {
        return $this->primarySubtag($declared) === $this->primarySubtag($expected);
    }

    private function primarySubtag(string $languageTag): string
    {
        return strtolower(explode('-', trim($languageTag))[0]);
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
