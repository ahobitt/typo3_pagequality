<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Check\Accessibility;

use Ahobitt\PageQuality\Check\CheckInterface;
use Ahobitt\PageQuality\Enum\Dimension;
use Ahobitt\PageQuality\Enum\Severity;
use Ahobitt\PageQuality\Model\AnalysisContext;
use Ahobitt\PageQuality\Model\CheckResult;

/**
 * A missing alt attribute and an empty one mean different things: the empty
 * attribute marks an image as decorative, which is a valid editorial decision.
 * Only the absent attribute is a defect.
 */
final readonly class ImageAltTextCheck implements CheckInterface
{
    public function getIdentifier(): string
    {
        return 'a11y.imageAltText';
    }

    public function getDimension(): Dimension
    {
        return Dimension::Accessibility;
    }

    public function run(AnalysisContext $context): CheckResult
    {
        $images = $context->document->getContentImages();

        if ($images === []) {
            return $this->result(Severity::NotApplicable, 'notApplicable');
        }

        $missing = [];
        foreach ($images as $image) {
            if (!$image->hasAttribute('alt')) {
                $missing[] = basename($image->getAttribute('src'));
            }
        }

        if ($missing !== []) {
            return $this->result(Severity::Problem, 'missing', [
                (string)count($missing),
                implode(', ', array_slice($missing, 0, 5)),
            ]);
        }

        return $this->result(Severity::Ok, 'ok', [(string)count($images)]);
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
            weight: 3,
        );
    }
}
