<?php

namespace Uploady\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use Uploady\Tests\Support\Browser;
use Uploady\Tests\Support\Response;
use Uploady\Tests\Support\TestCase;

final class DownloadTest extends TestCase
{
    private const CONTENT = '0123456789';

    private function upload(int $max_downloads = 0, string $name = 'report.zip', ?string $content = null): Response
    {
        // An empty ZIP file, followed by a comment
        $content ??= "PK\5\6" . str_repeat("\0", 16) . "\x0a\0" . self::CONTENT;
        $file = $this->loggedInUser('bob')->upload($name, $content);
        $this->app->query('UPDATE files SET file_settings = ?', [
            json_encode(['delete_at' => ['downloads' => $max_downloads, 'days' => 0]]),
        ]);

        return $file;
    }

    /**
     * The path of a direct link
     */
    private function direct(Response $file): string
    {
        return ltrim(parse_url($file->json('directlink'), PHP_URL_PATH), '/');
    }

    private function downloads(): int
    {
        return (int) $this->app->value('SELECT downloads FROM files');
    }

    /**
     * The headers of a response in lower case
     */
    private function headers(string $path, array $headers = [], ?Browser $browser = null): string
    {
        return strtolower(implode("\n", ($browser ?? $this->guest())->headers($path, $headers)));
    }

    public function testOnlyRealDownloadsAreCounted(): void
    {
        $id = $this->upload()->json('file_id');

        $this->guest()->get("download.php?file_id={$id}");
        $this->guest()->head("file.php?id={$id}&download=1");
        $this->loggedIn('bob')->get("file.php?id={$id}&download=1");
        $this->admin()->get("file.php?id={$id}&download=1");
        self::assertSame(0, $this->downloads(), 'Page views, checks and own downloads do not count');

        self::assertStringEndsWith(self::CONTENT, $this->guest()->get("file.php?id={$id}&download=1")->body);
        self::assertSame(1, $this->downloads());
        self::assertMatchesRegularExpression('#<dt>Downloads</dt>\s*<dd class="number"><bdi>1</bdi>#', $this->guest()->get("download.php?file_id={$id}")->body);
    }

    public function testDirectLinkFollowsTheDownloadLimit(): void
    {
        $file = $this->upload(2);
        $direct = $this->direct($file);

        self::assertSame(200, $this->guest()->get($direct)->status);
        self::assertSame(200, $this->guest()->get("file.php?id={$file->json('file_id')}&download=1")->status);

        self::assertSame(404, $this->guest()->get($direct)->status);
        $page = $this->guest()->get("file.php?id={$file->json('file_id')}&download=1")->location;
        self::assertSame(404, $this->guest()->get($page)->status);
        self::assertStringContainsString('This file is not available', $this->guest()->get($page)->body);
        self::assertSame(2, $this->downloads());
    }

    public function testOwnerCanRaiseTheLimitAfterItIsReached(): void
    {
        $file = $this->upload(1);
        $id = $file->json('file_id');
        $this->guest()->get($this->direct($file));
        $bob = $this->loggedIn('bob');

        self::assertSame(200, $bob->get("download.php?file_id={$id}")->status);
        self::assertSame(200, $bob->get($this->direct($file))->status);

        $bob->submit('actions/update_file.php?action=delete_settings', ['file_id' => $id, 'days' => 0, 'downloads' => 5], 'index.php');
        self::assertSame(200, $this->guest()->get($this->direct($file))->status);
    }

    public function testFileIsDeletedADayAfterTheLimitIsReached(): void
    {
        $file = $this->upload(1);
        $this->guest()->get($this->direct($file));
        $this->guest()->get($this->direct($file));
        self::assertCount(1, $this->filesOnDisk('bob'));

        $this->app->query('UPDATE files SET file_settings = ?', [
            json_encode(['limit_reached_at' => time() - 25 * 3600, 'delete_at' => ['downloads' => 1, 'days' => 0]]),
        ]);
        $this->guest()->get($this->direct($file));

        self::assertSame(0, $this->countFiles());
        self::assertSame([], $this->filesOnDisk('bob'));
    }

    public function testExpiredFileIsDeletedWhenTheDirectLinkIsOpened(): void
    {
        $file = $this->upload();
        $this->app->query('UPDATE files SET uploaded_at = ?, file_settings = ?', [
            gmdate('Y-m-d H:i:s', time() - 25 * 3600),
            json_encode(['delete_at' => ['downloads' => 0, 'days' => 1]]),
        ]);

        self::assertSame(404, $this->guest()->get($this->direct($file))->status);
        self::assertSame([], $this->filesOnDisk('bob'));
    }

    public function testDownloadCanBeResumed(): void
    {
        $file = $this->upload(1);
        $guest = $this->guest();
        $guest->get("file.php?id={$file->json('file_id')}&download=1");

        $rest = $guest->get($this->direct($file), ['Range: bytes=27-']);
        self::assertSame(206, $rest->status);
        self::assertSame(substr(self::CONTENT, 5), $rest->body);
        self::assertSame(1, $this->downloads());

        self::assertSame(404, $this->guest()->get($this->direct($file), ['Range: bytes=1-'])->status, 'Another visitor');
    }

    public function testPartsCannotBeUsedToAvoidTheLimit(): void
    {
        $file = $this->upload(1);

        $response = $this->guest()->get($this->direct($file), ['Range: bytes=1-']);

        self::assertSame(200, $response->status, 'The visitor gets the whole file, and it counts');
        self::assertSame(1, $this->downloads());
        self::assertSame(404, $this->guest()->get($this->direct($file), ['Range: bytes=0-0'])->status);
    }

    #[DataProvider('ranges')]
    public function testPartsOfAFile(string $range, int $status, string $content): void
    {
        $file = $this->upload(name: 'a.txt', content: self::CONTENT);

        $response = $this->guest()->get($this->direct($file), ["Range: {$range}"]);

        self::assertSame($status, $response->status);
        self::assertSame($content, $response->body);
    }

    public static function ranges(): array
    {
        return [
            ['bytes=0-3', 206, '0123'],
            ['bytes=4-', 206, '456789'],
            ['bytes=-3', 206, '789'],
            ['bytes=5-500', 206, '56789'],
            ['bytes=10-', 416, ''],
            ['bytes=3-1', 416, ''],
            ['bytes=-', 200, self::CONTENT],
            ['bytes=0-1,3-4', 200, self::CONTENT],
            ['lines=0-1', 200, self::CONTENT],
        ];
    }

    #[DataProvider('contentTypes')]
    public function testOnlySafeFilesAreShownInTheBrowser(string $name, string $content, string $type, string $disposition): void
    {
        $headers = $this->headers($this->direct($this->upload(name: $name, content: $content)));

        self::assertStringContainsString("content-type: {$type}", $headers);
        self::assertStringContainsString("content-disposition: {$disposition}", $headers);
        self::assertStringContainsString('x-content-type-options: nosniff', $headers);
        self::assertSame($name !== 'a.pdf', str_contains($headers, 'content-security-policy: ') && str_contains($headers, 'sandbox'));
    }

    public static function contentTypes(): array
    {
        return [
            'text' => ['a.txt', 'hello', 'text/plain; charset=utf-8', 'inline'],
            'SVG' => ['a.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>', 'image/svg+xml', 'inline'],
            'PDF' => ['a.pdf', "%PDF-1.4\n", 'application/pdf', 'inline'],
            'XML' => ['a.xml', '<?xml version="1.0"?><html xmlns="http://www.w3.org/1999/xhtml"/>', 'text/xml', 'attachment'],
            'JSON' => ['a.json', '{"a": 1}', 'application/json', 'attachment'],
        ];
    }

    public function testLimitedFileIsNotShownInTheBrowser(): void
    {
        $image = "GIF89a\1\0\1\0\x80\0\0\0\0\0\xff\xff\xff!\xf9\4\1\0\0\0\0,\0\0\0\0\1\0\1\0\0\2\2D\1\0;";
        $file = $this->upload(1, 'a.gif', $image);
        $id = $file->json('file_id');

        self::assertStringNotContainsString('file-preview', $this->guest()->get("download.php?file_id={$id}")->body);
        self::assertStringContainsString('file-preview', $this->loggedIn('bob')->get("download.php?file_id={$id}")->body);
        self::assertStringContainsString('attachment', $this->headers($this->direct($file)));

        $this->guest()->get($this->direct($file));
        self::assertSame(1, $this->downloads());
    }

    public function testBrowserKeepsImagesButAsksIfTheyAreStillAvailable(): void
    {
        $file = $this->upload(name: 'a.txt', content: 'hello');
        $headers = $this->headers($this->direct($file));
        preg_match('/^etag: (.+)$/m', $headers, $etag);

        self::assertStringContainsString('no-cache', $headers);
        self::assertStringNotContainsString('set-cookie', $headers, 'Embedded files must not create a session');
        self::assertSame(304, $this->guest()->get($this->direct($file), ["If-None-Match: {$etag[1]}"])->status);
        self::assertSame(200, $this->guest()->get($this->direct($file), ['If-None-Match: "other"'])->status);
    }

    public function testNameOfTheUploadIsUsed(): void
    {
        $id = $this->upload(name: 'Año "1".zip')->json('file_id');

        self::assertStringContainsString("filename*=utf-8''a%c3%b1o", $this->headers("file.php?id={$id}&download=1"));
    }

    #[DataProvider('unknownFiles')]
    public function testUnknownFileIsNotFound(string $path): void
    {
        $this->upload();

        self::assertSame(404, $this->guest()->get($path)->status);
    }

    public static function unknownFiles(): array
    {
        $bob = hash('sha256', 'bob');

        return [
            ["uploads/{$bob}/unknown.zip"],
            ["uploads/{$bob}/%25"],
            ["uploads/{$bob}/..%2F..%2Fconfig%2Fconfig.php"],
            ['uploads/..%2Fconfig/config.php'],
            ['uploads/unknown/a.zip'],
            ['file.php'],
            ['download.php'],
            ['download.php?file_id=unknown'],
            ['download.php?file_id[]=1'],
        ];
    }

    public function testFileWithoutARecordIsNotSent(): void
    {
        $this->upload();
        file_put_contents($this->app->path('uploads/' . hash('sha256', 'bob') . '/orphan.txt'), 'deleted long ago');

        self::assertSame(404, $this->guest()->get('uploads/' . hash('sha256', 'bob') . '/orphan.txt')->status);
    }

    public function testDatabaseOfAnOldVersionIsUpgraded(): void
    {
        $file = $this->upload();
        $this->app->query("DELETE FROM settings WHERE setting_key = 'db_version'");
        $this->app->query('ALTER TABLE files DROP INDEX user_id');

        self::assertSame(200, $this->guest()->get($this->direct($file))->status);

        self::assertSame('13', $this->app->value("SELECT setting_value FROM settings WHERE setting_key = 'db_version'"));
        self::assertCount(1, $this->app->query("SHOW INDEX FROM files WHERE Column_name = 'uploaded_at' AND Seq_in_index = 1"));
        self::assertCount(1, $this->app->query("SHOW INDEX FROM files WHERE Column_name = 'size' AND Seq_in_index = 2"));
        self::assertCount(1, $this->app->query("SHOW INDEX FROM files WHERE Column_name = 'file_id'"));
    }
}
