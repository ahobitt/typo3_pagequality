<?php

declare(strict_types=1);

namespace Ahobitt\PageQuality\Exception;

/**
 * A command could not do its job for a systematic reason.
 *
 * Thrown rather than returning an exit code because of how the scheduler runs
 * console commands: it discards their output and only checks the exit code,
 * so a failing task shows nothing but "Task failed to execute successfully".
 * The message of an exception, on the other hand, is what the scheduler
 * displays. On the command line Symfony renders it as an error block and
 * exits with 1, so nothing is lost there either.
 */
final class CommandFailedException extends \RuntimeException {}
