<?php

namespace Uploady\Tests;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

final class LanguagesTest extends TestCase
{
    private function source(): string
    {
        return getenv('UPLOADY_TEST_SOURCE') ?: __DIR__ . '/../../uploady';
    }

    private function load(string $file): array
    {
        return json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
    }

    public function testEveryTextInTheCodeExistsInEnglish(): void
    {
        $english = $this->load("{$this->source()}/languages/en.json");
        $missing = [];

        foreach (
            new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
                $this->source(),
                FilesystemIterator::SKIP_DOTS | FilesystemIterator::UNIX_PATHS
            )) as $file
        ) {
            if ($file->getExtension() !== 'php' || str_contains($file->getPathname(), '/vendor/')) {
                continue;
            }

            // A text with ?? has a default in the code
            preg_match_all(
                '/\$lang\[["\'](\w+)["\']\]\[["\'](\w+)["\']\](\s*\?\?)?/',
                file_get_contents($file->getPathname()),
                $texts,
                PREG_SET_ORDER
            );

            foreach ($texts as $text) {
                if (!isset($text[3]) && !isset($english[$text[1]][$text[2]])) {
                    $missing[] = "{$text[1]}.{$text[2]} in {$file->getFilename()}";
                }
            }
        }

        self::assertSame([], $missing);
    }

    public function testLanguageFilesAreValid(): void
    {
        $english = $this->load("{$this->source()}/languages/en.json");

        foreach (glob("{$this->source()}/languages/*.json") as $file) {
            foreach ($this->load($file) as $group => $texts) {
                self::assertArrayHasKey($group, $english, basename($file));
                self::assertContainsOnlyString($texts, basename($file));
            }
        }
    }
}
