<?php

namespace Uploady;

/**
 * Store the changes that an admin makes to the code and the texts of the website
 *
 * They are in the upload folder, because the other folders are replaced by an
 * update or a new container.
 *
 * @package Uploady
 * @version 3.0.x
 * @author fariscode <farisksa79@gmail.com>
 * @license MIT
 * @link https://github.com/farisc0de/Uploady
 */
class CustomFiles
{
    /**
     * Get the path of a file
     *
     * @param string $name
     *  The name of the file, for example languages/en.json
     * @return string
     *  Return the path. The file may not exist
     */
    public static function path($name): string
    {
        return APP_PATH . UPLOAD_FOLDER . "/settings/{$name}";
    }

    /**
     * Save a file
     *
     * @param string $name
     *  The name of the file
     * @param string $content
     *  The new content
     * @return bool
     *  Return true if the file was saved
     */
    public static function save($name, $content): bool
    {
        $path = self::path($name);

        if (!is_dir(dirname($path)) && !@mkdir(dirname($path), 0755, true)) {
            return false;
        }

        // Renaming a copy makes sure that nobody reads a file that is not complete
        return @file_put_contents("{$path}.tmp", $content) === strlen($content)
            && @rename("{$path}.tmp", $path);
    }

    /**
     * Get the custom CSS or JavaScript code
     *
     * @param string $type
     *  css or js
     * @return string
     *  Return the code
     */
    public static function code($type): string
    {
        return (string) @file_get_contents(APP_PATH . self::codeFile($type));
    }

    /**
     * Get the address of the custom CSS or JavaScript code
     *
     * @param string $type
     *  css or js
     * @return string
     *  Return the path on the website. It changes with the file, so that browsers
     *  do not show an old version
     */
    public static function codeUrl($type): string
    {
        $file = self::codeFile($type);

        return "/{$file}?v=" . (int) @filemtime(APP_PATH . $file);
    }

    /**
     * Get the file with the custom CSS or JavaScript code
     *
     * @param string $type
     *  css or js
     * @return string
     *  Return the path in the application folder
     */
    private static function codeFile($type): string
    {
        return is_file(self::path("custom.{$type}"))
            ? UPLOAD_FOLDER . "/settings/custom.{$type}"
            // The code was saved here before v3.1.10
            : "assets/{$type}/custom.{$type}";
    }
}
