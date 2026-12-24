<?php

namespace Uploady\Handler;

/**
 * A class that handles error and exception
 *
 * @package Uploady
 * @version 3.0.x
 * @author fariscode <farisksa79@protonmail.com>
 * @license MIT
 * @link https://github.com/farisc0de/Uploady
 */

class ErrorHandler
{
    /**
     * Register error handler
     *
     * @return bool
     */
    public static function handleError(int $errno, string $errstr, string $errfile, int $errline): bool
    {
        // Errors that are suppressed with @ are expected
        if (!(error_reporting() & $errno)) {
            return false;
        }

        throw new \ErrorException($errstr, 0, $errno, $errfile, $errline);
    }

    /**
     * Handle exception
     *
     * @param \Throwable $exception
     * @return void
     */
    public static function handleException(\Throwable $exception): void
    {
        http_response_code(500);

        // The details can contain server paths and queries, so they are only logged
        error_log((string) $exception);

        echo json_encode(["message" => "An unexpected error has occurred"]);
    }
}
