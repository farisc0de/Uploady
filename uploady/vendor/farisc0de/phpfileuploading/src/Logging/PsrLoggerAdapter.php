<?php

namespace Farisc0de\PhpFileUploading\Logging;

use Psr\Log\LoggerInterface as PsrLoggerInterface;

/**
 * Lets any PSR-3 logger (Monolog, etc.) be used with this library
 *
 * Requires the psr/log package, which every PSR-3 logger already depends on.
 *
 * @package PhpFileUploading
 */
class PsrLoggerAdapter implements LoggerInterface
{
    public function __construct(private PsrLoggerInterface $logger)
    {
    }

    public function emergency(string|\Stringable $message, array $context = []): void
    {
        $this->logger->emergency($message, $context);
    }

    public function alert(string|\Stringable $message, array $context = []): void
    {
        $this->logger->alert($message, $context);
    }

    public function critical(string|\Stringable $message, array $context = []): void
    {
        $this->logger->critical($message, $context);
    }

    public function error(string|\Stringable $message, array $context = []): void
    {
        $this->logger->error($message, $context);
    }

    public function warning(string|\Stringable $message, array $context = []): void
    {
        $this->logger->warning($message, $context);
    }

    public function notice(string|\Stringable $message, array $context = []): void
    {
        $this->logger->notice($message, $context);
    }

    public function info(string|\Stringable $message, array $context = []): void
    {
        $this->logger->info($message, $context);
    }

    public function debug(string|\Stringable $message, array $context = []): void
    {
        $this->logger->debug($message, $context);
    }

    public function log(string $level, string|\Stringable $message, array $context = []): void
    {
        $this->logger->log($level, $message, $context);
    }
}
