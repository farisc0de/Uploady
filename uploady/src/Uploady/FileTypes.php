<?php

namespace Uploady;

use Farisc0de\PhpFileUploading\Utility;

/**
 * The file types that can be uploaded
 *
 * @package Uploady
 * @version 3.0.x
 * @author fariscode <farisksa79@gmail.com>
 * @license MIT
 * @link https://github.com/farisc0de/Uploady
 */
class FileTypes
{
    /**
     * Other names that PHP detects for the supported types
     */
    private const DETECTED_MIME_TYPES = [
        'text/xml',
        'text/rtf',
        'image/vnd.microsoft.icon',
        'image/x-ms-bmp',
        'application/x-rar',
        'application/x-gzip',
        'application/x-ole-storage',
        'application/CDFV2',
        'application/ogg',
        'application/java-archive',
        'application/vnd.adobe.flash.movie',
        'application/vnd.ms-opentype',
        'application/font-woff',
        'font/sfnt',
        'audio/x-wav',
        'audio/x-flac',
        'audio/x-m4a',
        'audio/x-hx-aac-adts',
        'video/x-ms-asf',
    ];

    /**
     * Types that the library does not allow, because browsers can run scripts in them.
     * Uploady sends all files with a policy that stops scripts, see FileResponse
     */
    private const SANDBOXED_TYPES = ['svg' => 'image/svg+xml', 'xml' => 'application/xml'];

    /**
     * Get the supported extensions and their MIME types
     *
     * @return array
     *  Return the MIME types with the extensions as keys
     */
    public static function mimeTypeMap(): array
    {
        $filter = APP_PATH . 'vendor/farisc0de/phpfileuploading/src/filter.json';

        return json_decode(file_get_contents($filter), true)['extensions'] + self::SANDBOXED_TYPES;
    }

    /**
     * Allow the supported types that the library does not allow
     *
     * @param \Farisc0de\PhpFileUploading\Upload $upload
     *  An object from the Upload class, after enableProtection
     * @return void
     */
    public static function allowAll($upload): void
    {
        foreach (self::SANDBOXED_TYPES as $extension => $type) {
            $upload->allowFileType($extension, $type);
        }
    }

    /**
     * Get the supported extensions
     *
     * @return array
     *  Return the extensions without a dot
     */
    public static function extensions(): array
    {
        return array_keys(self::mimeTypeMap());
    }

    /**
     * Get the MIME types that a file can have
     *
     * @param string $filename
     *  The name of the uploaded file
     * @return array
     *  Return the MIME types
     */
    public static function mimeTypes($filename): array
    {
        $types = array_merge(array_values(self::mimeTypeMap()), self::DETECTED_MIME_TYPES);

        // DAT files can contain anything, so PHP does not know their type
        if (strtolower(pathinfo($filename, PATHINFO_EXTENSION)) === 'dat') {
            $types[] = 'application/octet-stream';
        }

        return array_values(array_unique($types));
    }

    /**
     * Get the largest file that can be uploaded
     *
     * @param string $size_limit
     *  The limit of Uploady, for example 150 MB
     * @param bool $in_parts
     *  Files that arrive in several parts can be larger than the limits of PHP
     * @return float
     *  Return the limit in bytes. It is lower if PHP only accepts smaller files
     */
    public static function maxSize($size_limit, $in_parts = false): float
    {
        if ($in_parts) {
            return (new Utility())->sizeInBytes($size_limit);
        }

        $limits = [
            (new Utility())->sizeInBytes($size_limit),
            ini_parse_quantity(ini_get('upload_max_filesize')),
            ini_parse_quantity(ini_get('post_max_size')),
        ];

        // PHP uses 0 for no limit
        return min(array_filter($limits, fn($limit) => $limit > 0) ?: [0]);
    }

    /**
     * Check if PHP ignored the upload because it is larger than post_max_size
     *
     * @return bool
     *  Return true if the request had a body that PHP did not read
     */
    public static function isRequestTooLarge(): bool
    {
        return empty($_FILES) && empty($_POST) && ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;
    }

    /**
     * Get the size of the largest upload as a text
     *
     * @param string $size_limit
     *  The limit of the role, for example 150 MB
     * @param bool $in_parts
     *  Files can arrive in several parts
     * @return string
     *  Return the size, for example 1.5 MB
     */
    public static function maxSizeText($size_limit, $in_parts = false): string
    {
        return self::sizeText(self::maxSize($size_limit, $in_parts));
    }

    /**
     * Get a size as a short text
     *
     * @param int|float $bytes
     *  The size in bytes
     * @return string
     *  Return the size, for example 1.5 MB
     */
    public static function sizeText($bytes): string
    {
        $unit = min(4, (int) floor(log(max(1, $bytes), 1024)));

        return round($bytes / 1024 ** $unit, 1) . ' ' . ['B', 'KB', 'MB', 'GB', 'TB'][$unit];
    }

    /**
     * Get the name of an upload in a form that can be stored
     *
     * Programs can send names in any encoding. JSON only supports UTF-8, so the file
     * could be saved without its name and its links.
     *
     * @param string $filename
     *  The name from the request
     * @return string
     *  Return the name in UTF-8 and without control characters
     */
    public static function cleanFilename($filename): string
    {
        if (!mb_check_encoding($filename, 'UTF-8')) {
            $filename = mb_convert_encoding($filename, 'UTF-8', 'Windows-1252');
        }

        return preg_replace('/[\x00-\x1F\x7F]/', '', $filename);
    }
}
