<?php

namespace Uploady;

use Farisc0de\PhpFileUploading\Storage\LocalStorage;

/**
 * Store a file without copying it
 *
 * Copying a large file takes long and needs its space twice. A second link to the same
 * data is enough, because the first one is deleted after the upload.
 *
 * @package Uploady
 * @version 3.0.x
 * @author fariscode <farisksa79@gmail.com>
 * @license MIT
 * @link https://github.com/farisc0de/Uploady
 */
class LinkStorage extends LocalStorage
{
    /**
     * Link storage class constructor
     *
     * @param string $folder
     *  The folder of the user
     * @param int $folder_permission
     *  The permission of new folders
     * @param int $file_permission
     *  The permission of new files
     * @param string|null $url
     *  The address of the folder
     * @return void
     */
    public function __construct(private string $folder, int $folder_permission, private int $file_permission, ?string $url)
    {
        parent::__construct($folder, $folder_permission, $file_permission, $url);
    }

    /**
     * Store a file
     *
     * @param string $path
     *  The name of the new file
     * @param resource $contents
     *  The open file
     * @param array $config
     *  Options of the library
     * @return void
     */
    public function writeStream(string $path, $contents, array $config = []): void
    {
        $source = stream_get_meta_data($contents)['uri'] ?? '';
        $target = $this->folder . DIRECTORY_SEPARATOR . basename($path);

        // It is not possible between two disks, or if the name is reserved
        if (!file_exists($target) && @link($source, $target)) {
            chmod($target, $this->file_permission);

            return;
        }

        parent::writeStream($path, $contents, $config);
    }
}
