<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Enum;

/**
 * What happened when a provider was asked about a page.
 *
 * "No data" and "error" are kept strictly apart: a page nobody visits is a
 * finding, a service that did not answer is not. Showing zero page views for a
 * page whose numbers simply could not be fetched would be a false statement.
 */
enum ProviderStatus: string
{
    case Ok = 'ok';
    case NoData = 'no_data';
    /**
     * The service answered, but its answer was cut off, so a missing page
     * may simply lie beyond the cut. Not evidence of zero.
     */
    case NotReturned = 'not_returned';
    case Error = 'error';
    case Disabled = 'disabled';
}
