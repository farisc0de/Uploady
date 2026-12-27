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
     * Get the custom code
     *
     * @param string $type
     *  css, js or head
     * @return string
     *  Return the code
     */
    public static function code($type): string
    {
        return (string) @file_get_contents(APP_PATH . self::codeFile($type));
    }

    /**
     * Get the name of the file with a custom code
     *
     * @param string $type
     *  css, js or head
     * @return string
     */
    public static function codeName($type): string
    {
        // The browser must not open the file as a page
        return 'custom.' . ($type === 'head' ? 'head.txt' : $type);
    }

    /**
     * Check if custom scripts must not run on a page
     *
     * They must not see passwords and codes, or stop somebody from logging in.
     *
     * @param string $script
     *  The path of the page
     * @return bool
     *  This is only known after the whole page was created
     */
    public static function isPrivatePage($script): bool
    {
        return Form::hasPassword()
            || in_array($script, ['auth.php', 'profile/auth.php', 'forgot-password.php', 'resend-activation.php'], true);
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
     * Get the file with the custom code
     *
     * @param string $type
     *  css, js or head
     * @return string
     *  Return the path in the application folder
     */
    private static function codeFile($type): string
    {
        $name = self::codeName($type);

        return is_file(self::path($name))
            ? UPLOAD_FOLDER . "/settings/{$name}"
            // The code was saved here before v3.1.10
            : "assets/{$type}/custom.{$type}";
    }
}
