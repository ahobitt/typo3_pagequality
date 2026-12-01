<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Exception;

/**
 * A request to an analytics service failed. The message never contains a
 * token or credential; clients redact before throwing.
 */
final class AnalyticsRequestFailedException extends \RuntimeException {}
