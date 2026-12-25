<?php

namespace Uploady;

/**
 * Send an uploaded file to the browser
 *
 * @package Uploady
 * @version 3.0.x
 * @author fariscode <farisksa79@gmail.com>
 * @license MIT
 * @link https://github.com/farisc0de/Uploady
 */
class FileResponse
{
    /**
     * Files that are safe to open in the browser. Everything else is downloaded
     */
    private const INLINE_TYPES = '#^(image/(png|jpeg|gif|webp|bmp|x-ms-bmp|avif|x-icon|vnd\.microsoft\.icon)|audio/(mpeg|mp4|x-m4a|ogg|wav|x-wav|flac|x-flac|aac|x-hx-aac-adts|webm)|video/(mp4|x-m4v|webm|ogg|quicktime|3gpp)|application/(pdf|ogg)|text/plain)$#';

    /**
     * The MIME type of the content
     *
     * @var string
     */
    private string $type;

    /**
     * File response class constructor
     *
     * @param string $path
     *  The path of the file
     * @param string $name
     *  The name that is used if the file is saved
     * @return void
     */
    public function __construct(private string $path, private string $name)
    {
        $this->type = (new \finfo(FILEINFO_MIME_TYPE))->file($path) ?: 'application/octet-stream';

        // PHP often detects SVG images as XML or text
        if (
            strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'svg' &&
            in_array($this->type, ['image/svg+xml', 'image/svg', 'text/xml', 'application/xml', 'text/plain', 'text/html'], true)
        ) {
            $this->type = 'image/svg+xml';
        }
    }

    /**
     * Get the path of an uploaded file
     *
     * @param string $user_id
     *  The folder of the user
     * @param string $name
     *  The stored name of the file
     * @return string|null
     *  Return the path or null if the file does not exist in the upload folder
     */
    public static function findPath($user_id, $name): ?string
    {
        $root = realpath(APP_PATH . UPLOAD_FOLDER);
        $path = realpath("{$root}/" . basename($user_id) . "/" . basename($name));

        return $root && $path && is_file($path) && str_starts_with($path, $root . DIRECTORY_SEPARATOR) ? $path : null;
    }

    /**
     * Check if the browser can show the file
     *
     * @return bool
     */
    public function isViewable(): bool
    {
        // The sandbox policy stops scripts in SVG images
        return $this->type === 'image/svg+xml' || preg_match(self::INLINE_TYPES, $this->type) === 1;
    }

    /**
     * Check if the browser already has the current version of the file
     *
     * @return bool
     */
    public function isCached(): bool
    {
        return trim($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $this->etag();
    }

    /**
     * Get the part of the file that the browser asks for
     *
     * @return array|null
     *  Return the first and the last byte, null for the whole file, or an empty
     *  array if the part does not exist
     */
    public function range(): ?array
    {
        $size = filesize($this->path);

        // The part belongs to an older version of the file
        if (isset($_SERVER['HTTP_IF_RANGE']) && trim($_SERVER['HTTP_IF_RANGE']) !== $this->etag()) {
            return null;
        }

        // Several parts at once are not supported, which is allowed
        if (!preg_match('/^bytes=(\d*)-(\d*)$/', trim($_SERVER['HTTP_RANGE'] ?? ''), $part) || $part[1] . $part[2] === '') {
            return null;
        }

        [$start, $end] = $part[1] === ''
            ? [max(0, $size - (int) $part[2]), $size - 1]
            : [(int) $part[1], $part[2] === '' ? $size - 1 : min((int) $part[2], $size - 1)];

        return $start <= $end && $start < $size ? [$start, $end] : [];
    }

    /**
     * Send the file
     *
     * @param bool $download
     *  Save the file instead of showing it
     * @param array|null $range
     *  The first and the last byte or null for the whole file
     * @return void
     */
    public function send(bool $download, ?array $range = null): void
    {
        $size = filesize($this->path);

        header('X-Content-Type-Options: nosniff');
        // The browser has to ask again, because the file can expire
        header('Cache-Control: private, no-cache');
        header('ETag: ' . $this->etag());
        header('Accept-Ranges: bytes');
        // PHP adds these to pages with a session
        header_remove('Pragma');
        header_remove('Expires');

        if (!$download && $this->isCached()) {
            http_response_code(304);
            return;
        }

        if ($range === []) {
            http_response_code(416);
            header("Content-Range: bytes */{$size}");
            return;
        }

        // Browsers can't open PDF files with a sandbox policy
        if ($this->type !== 'application/pdf') {
            header("Content-Security-Policy: default-src 'none'; img-src 'self' data:; media-src 'self'; style-src 'unsafe-inline'; sandbox");
        }

        header('Content-Type: ' . ($this->type === 'text/plain' ? 'text/plain; charset=utf-8' : $this->type));
        header(sprintf(
            "Content-Disposition: %s; filename=\"%s\"; filename*=UTF-8''%s",
            $download ? 'attachment' : 'inline',
            preg_replace('/[^\w .()-]/', '_', $this->name),
            rawurlencode($this->name)
        ));

        [$start, $end] = $range ?? [0, $size - 1];

        if ($range !== null) {
            http_response_code(206);
            header("Content-Range: bytes {$start}-{$end}/{$size}");
        }

        header('Content-Length: ' . ($end - $start + 1));

        if ($_SERVER['REQUEST_METHOD'] !== 'HEAD') {
            $this->stream($start, $end - $start + 1);
        }
    }

    /**
     * Send a part of the file without loading it into the memory
     *
     * @param int $start
     *  The first byte
     * @param int $length
     *  The number of bytes
     * @return void
     */
    private function stream(int $start, int $length): void
    {
        set_time_limit(0);

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        $file = fopen($this->path, 'rb');
        fseek($file, $start);

        while ($length > 0 && !connection_aborted() && ($chunk = fread($file, min(262144, $length))) !== false && $chunk !== '') {
            echo $chunk;
            flush();
            $length -= strlen($chunk);
        }

        fclose($file);
    }

    /**
     * Get an id that changes with the file
     *
     * @return string
     */
    private function etag(): string
    {
        return sprintf('"%x-%x"', filemtime($this->path), filesize($this->path));
    }
}
