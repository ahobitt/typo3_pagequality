<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Ai;

use Ahobitt\PageQuality\Exception\AiRequestFailedException;
use Ahobitt\PageQuality\Model\SuggestionRequest;
use Ahobitt\PageQuality\Model\SuggestionResult;

/**
 * The seam between TYPO3 and whatever model is running.
 *
 * The same interface is meant to carry alt text suggestions later on; only the
 * request object and one method signature would be added.
 */
interface SuggestionProviderInterface
{
    public function isAvailable(): bool;

    /**
     * @param bool $useCache False to force a fresh request, e.g. from the
     *                       command line check, where a cached answer would
     *                       hide what the model does right now
     * @throws AiRequestFailedException
     */
    public function suggestMetaDescriptions(SuggestionRequest $request, bool $useCache = true): SuggestionResult;
}
