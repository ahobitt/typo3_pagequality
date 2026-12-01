<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analysis;

use Ahobitt\PageQuality\Exception\PageNotRenderableException;
use Ahobitt\PageQuality\Model\AnalysisContext;

/**
 * Fetches the rendered frontend of a page for analysis.
 *
 * An interface rather than the concrete class, so consumers can be tested
 * without a database and a running frontend - the implementation is final, and
 * a final class cannot be substituted in a test.
 */
interface PageDocumentFactoryInterface
{
    /**
     * @throws PageNotRenderableException
     */
    public function createContext(int $pageUid, int $languageId = 0): AnalysisContext;
}
