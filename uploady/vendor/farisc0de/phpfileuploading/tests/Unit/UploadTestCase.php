<?php

namespace Farisc0de\PhpFileUploading\Tests\Unit;

use Farisc0de\PhpFileUploading\File;
use Farisc0de\PhpFileUploading\Utility;
use PHPUnit\Framework\TestCase;

abstract class UploadTestCase extends TestCase
{
    protected string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/phpfileuploading_test_' . uniqid();
        mkdir($this->dir . '/storage', 0755, true);
    }

    protected function tearDown(): void
    {
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($this->dir);
    }

    protected function makeFile(string $name, string $contents): File
    {
        $path = tempnam($this->dir, 'tmp');
        file_put_contents($path, $contents);

        return new File([
            'name' => $name,
            'type' => 'application/octet-stream',
            'tmp_name' => $path,
            'error' => UPLOAD_ERR_OK,
            'size' => strlen($contents),
        ], new Utility());
    }

    protected function noFile(): File
    {
        return new File(
            ['name' => '', 'type' => '', 'tmp_name' => '', 'error' => UPLOAD_ERR_NO_FILE, 'size' => 0],
            new Utility()
        );
    }

    /**
     * @return string[]
     */
    protected function storedFiles(): array
    {
        return array_values(array_diff(scandir($this->dir . '/storage'), ['.', '..']));
    }
}
