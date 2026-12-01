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
 * Presence and length of the meta description. This is the check the AI
 * suggestion feature hooks into: the finding carries the edit target of the
 * description field, so the backend can offer to generate one right there.
 */
final readonly class MetaDescriptionCheck implements CheckInterface
{
    public const MIN_LENGTH = 120;
    public const MAX_LENGTH = 158;

    public function getIdentifier(): string
    {
        return 'seo.metaDescription';
    }

    public function getDimension(): Dimension
    {
        return Dimension::Seo;
    }

    public function run(AnalysisContext $context): CheckResult
    {
        $description = $context->document->getMetaContent('description');
        $length = mb_strlen($description);
        $target = EditTarget::pageProperties($context->getEditablePageUid(), 'description');

        if ($description === '') {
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
