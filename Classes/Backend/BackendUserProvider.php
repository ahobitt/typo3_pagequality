<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Backend;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;

/**
 * The one place that answers "who is logged in".
 *
 * There used to be four: two read the request attribute and fell back to the
 * global, two read only the attribute. The two without the fallback were the
 * AJAX endpoints - which is exactly where "Analyse now" returned 403 while the
 * surrounding module worked. Duplicated resolution was the defect, so it is
 * resolved once here.
 *
 * The request attribute is preferred where it exists; the global is what the
 * BackendUserAuthenticator middleware reliably sets.
 */
final readonly class BackendUserProvider
{
    public function resolve(?ServerRequestInterface $request = null): ?BackendUserAuthentication
    {
        $fromRequest = $request?->getAttribute('backend.user');
        if ($fromRequest instanceof BackendUserAuthentication) {
            return $fromRequest;
        }

        $fromGlobals = $GLOBALS['BE_USER'] ?? null;

        return $fromGlobals instanceof BackendUserAuthentication ? $fromGlobals : null;
    }

    /**
     * The analysis renders the live frontend, not a workspace draft.
     */
    public function isInLiveWorkspace(BackendUserAuthentication $backendUser): bool
    {
        return (int)$backendUser->workspace === 0;
    }
}
