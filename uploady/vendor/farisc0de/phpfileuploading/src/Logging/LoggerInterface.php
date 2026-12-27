<?php

namespace Farisc0de\PhpFileUploading\Logging;

/**
 * Logger interface with the same methods as PSR-3
 *
 * To use a PSR-3 logger (Monolog, etc.), wrap it in PsrLoggerAdapter.
 *
 * @package PhpFileUploading
 */
interface LoggerInterface
{
    /**
     * System is unusable.
     */
    public function emergency(string|\Stringable $message, array $context = []): void;

    /**
     * Action must be taken immediately.
     */
    public function alert(string|\Stringable $message, array $context = []): void;

    /**
     * Critical conditions.
     */
    public function critical(string|\Stringable $message, array $context = []): void;

    /**
     * Runtime errors that do not require immediate action.
     */
    public function error(string|\Stringable $message, array $context = []): void;

    /**
     * Exceptional occurrences that are not errors.
     */
    public function warning(string|\Stringable $message, array $context = []): void;

    /**
     * Normal but significant events.
     */
    public function notice(string|\Stringable $message, array $context = []): void;

    /**
     * Interesting events.
     */
    public function info(string|\Stringable $message, array $context = []): void;

    /**
     * Detailed debug information.
     */
    public function debug(string|\Stringable $message, array $context = []): void;

    /**
     * Logs with an arbitrary level.
     */
    public function log(string $level, string|\Stringable $message, array $context = []): void;
}
