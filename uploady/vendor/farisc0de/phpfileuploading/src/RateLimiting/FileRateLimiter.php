<?php

namespace Farisc0de\PhpFileUploading\RateLimiting;

use RuntimeException;

/**
 * File-based rate limiter for persistent rate limiting across requests
 *
 * @package PhpFileUploading
 */
class FileRateLimiter implements RateLimiterInterface
{
    private int $limit;
    private int $window;
    private string $storagePath;

    /**
     * @param string $storagePath Directory to store rate limit data
     * @param int $limit Maximum number of requests allowed
     * @param int $window Time window in seconds
     */
    public function __construct(string $storagePath, int $limit = 60, int $window = 60)
    {
        $this->storagePath = rtrim($storagePath, DIRECTORY_SEPARATOR);
        $this->limit = $limit;
        $this->window = $window;

        $this->ensureStorageExists();
    }

    public function isAllowed(string $identifier): bool
    {
        $data = $this->getData($identifier);
        $this->cleanExpired($data);

        return count($data['hits']) < $this->limit;
    }

    public function hit(string $identifier): void
    {
        $this->updateData($identifier, function (array &$data): void {
            $data['hits'][] = time();
        });
    }

    public function getRemainingAttempts(string $identifier): int
    {
        $data = $this->getData($identifier);
        $this->cleanExpired($data);

        return max(0, $this->limit - count($data['hits']));
    }

    public function getRetryAfter(string $identifier): int
    {
        $data = $this->getData($identifier);

        if (empty($data['hits'])) {
            return 0;
        }

        $oldestHit = min($data['hits']);
        $expiresAt = $oldestHit + $this->window;

        return max(0, $expiresAt - time());
    }

    public function reset(string $identifier): void
    {
        $file = $this->getFilePath($identifier);
        if (file_exists($file)) {
            unlink($file);
        }
    }

    public function getConfig(): array
    {
        return [
            'limit' => $this->limit,
            'window' => $this->window,
        ];
    }

    /**
     * Check rate limit and return result object
     *
     * The check and the hit happen under one lock, so concurrent requests cannot exceed the limit.
     */
    public function check(string $identifier): RateLimitResult
    {
        return $this->updateData($identifier, function (array &$data) use ($identifier): RateLimitResult {
            $allowed = count($data['hits']) < $this->limit;

            if ($allowed) {
                $data['hits'][] = time();
            }

            return new RateLimitResult(
                $allowed,
                $this->limit,
                max(0, $this->limit - count($data['hits'])),
                empty($data['hits']) ? 0 : max(0, min($data['hits']) + $this->window - time()),
                $identifier
            );
        });
    }

    /**
     * Get data for an identifier
     */
    private function getData(string $identifier): array
    {
        $file = $this->getFilePath($identifier);

        if (!file_exists($file)) {
            return ['hits' => []];
        }

        $handle = $this->openLocked($file, 'rb', LOCK_SH);

        try {
            return $this->decode(stream_get_contents($handle));
        } finally {
            fclose($handle);
        }
    }

    /**
     * Read, modify and save data for an identifier while holding an exclusive lock
     */
    private function updateData(string $identifier, callable $update): mixed
    {
        $file = $this->getFilePath($identifier);
        $handle = $this->openLocked($file, 'c+b', LOCK_EX);

        try {
            $data = $this->decode(stream_get_contents($handle));
            $this->cleanExpired($data);

            $result = $update($data);

            $content = json_encode($data, JSON_THROW_ON_ERROR);
            if (!ftruncate($handle, 0) || !rewind($handle) || fwrite($handle, $content) !== strlen($content)) {
                throw new RuntimeException("Failed to save rate limit data: {$file}");
            }

            return $result;
        } finally {
            fclose($handle);
        }
    }

    /**
     * @return resource
     */
    private function openLocked(string $file, string $mode, int $lock)
    {
        $handle = fopen($file, $mode);
        if ($handle === false || !flock($handle, $lock)) {
            throw new RuntimeException("Failed to open rate limit data: {$file}");
        }

        return $handle;
    }

    private function decode(string|false $content): array
    {
        $data = json_decode((string)$content, true);

        return is_array($data) && is_array($data['hits'] ?? null) ? $data : ['hits' => []];
    }

    /**
     * Get file path for an identifier
     */
    private function getFilePath(string $identifier): string
    {
        // Hash the identifier to create a safe filename
        $hash = hash('sha256', $identifier);
        return $this->storagePath . DIRECTORY_SEPARATOR . $hash . '.json';
    }

    /**
     * Remove expired hits from data
     */
    private function cleanExpired(array &$data): void
    {
        $cutoff = time() - $this->window;
        $data['hits'] = array_values(array_filter(
            $data['hits'],
            fn($timestamp) => $timestamp > $cutoff
        ));
    }

    /**
     * Ensure storage directory exists
     */
    private function ensureStorageExists(): void
    {
        if (!is_dir($this->storagePath)) {
            if (!mkdir($this->storagePath, 0755, true)) {
                throw new RuntimeException("Failed to create rate limit storage directory: {$this->storagePath}");
            }
        }

        if (!is_writable($this->storagePath)) {
            throw new RuntimeException("Rate limit storage directory is not writable: {$this->storagePath}");
        }
    }

    /**
     * Clean up old rate limit files
     */
    public function cleanup(): int
    {
        $deleted = 0;
        $cutoff = time() - ($this->window * 2); // Keep files for 2x the window

        foreach (glob($this->storagePath . '/*.json') as $file) {
            $mtime = filemtime($file);
            if ($mtime !== false && $mtime < $cutoff) {
                if (unlink($file)) {
                    $deleted++;
                }
            }
        }

        return $deleted;
    }
}
