<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Analysis;

/**
 * Which page types the analysis looks at: standard pages only.
 *
 * Every other core type either renders nothing of its own (folder, spacer) or
 * answers with a redirect (shortcut, mount point, link to an external URL).
 * Analysing a redirecting page would report on its target under the wrong
 * page - and for "link to external URL" that target can be any address,
 * including one inside the server's own network.
 *
 * One place for the rule, shared by the page tree walk, the fetch and the page
 * module panel, so the three cannot drift apart.
 */
final class AnalysablePageType
{
    public const STANDARD = 1;

    /**
     * @var list<int>
     */
    private const ANALYSABLE = [self::STANDARD];

    public static function isAnalysable(int $doktype): bool
    {
        return in_array($doktype, self::ANALYSABLE, true);
    }
}
