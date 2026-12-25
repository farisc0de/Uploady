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

    /**
     * The texts that are used in the code
     */
    private function usedTexts(): array
    {
        $used = [];

        foreach (
            new RecursiveIteratorIterator(new RecursiveDirectoryIterator(
                $this->source(),
                FilesystemIterator::SKIP_DOTS | FilesystemIterator::UNIX_PATHS
            )) as $file
        ) {
            if ($file->getExtension() !== 'php' || str_contains($file->getPathname(), '/vendor/')) {
                continue;
            }

            preg_match_all(
                '/\$lang\[["\'](\w+)["\']\]\[["\'](\w+)["\']\]/',
                file_get_contents($file->getPathname()),
                $texts,
                PREG_SET_ORDER
            );

            foreach ($texts as $text) {
                $used["{$text[1]}.{$text[2]}"] = [$text[1], $text[2]];
            }
        }

        return $used;
    }

    public function testEveryTextIsTranslated(): void
    {
        $used = $this->usedTexts();
        self::assertGreaterThan(200, count($used));

        foreach (glob("{$this->source()}/languages/*.json") as $file) {
            $texts = $this->load($file);

            self::assertSame(
                [],
                array_keys(array_filter($used, fn($text) => trim($texts[$text[0]][$text[1]] ?? '') === '')),
                basename($file)
            );
        }
    }

    /**
     * Some of these keys are put together in the code, so the test above does not find them
     */
    public function testTextsOfTheAdminPanelAreTranslated(): void
    {
        $english = $this->load("{$this->source()}/languages/en.json")['admin'];

        foreach (glob("{$this->source()}/languages/*.json") as $file) {
            $texts = $this->load($file)['admin'];

            self::assertSame(array_keys($english), array_keys(array_filter($texts)), basename($file));
            self::assertSame(1, preg_match('/\{from\}.+\{to\}.+\{total\}/', $texts['results']), basename($file));
        }
    }

    /**
     * An apostrophe in a translation would end the string
     */
    public function testTextsInScriptsAreEncoded(): void
    {
        foreach (glob("{$this->source()}/{*,profile/*,components/*}.php", GLOB_BRACE) as $file) {
            preg_match_all('#<script\b[^>]*>.*?</script>#s', file_get_contents($file), $scripts);

            self::assertDoesNotMatchRegularExpression('/<\?= ?\$lang/', implode($scripts[0]), basename($file));
        }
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
