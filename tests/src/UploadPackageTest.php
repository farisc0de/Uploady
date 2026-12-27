<?php

namespace Uploady\Tests;

use CURLStringFile;
use Uploady\Tests\Support\Response;
use Uploady\Tests\Support\TestCase;

/**
 * What must not change if the package PhpFileUploading is updated
 */
final class UploadPackageTest extends TestCase
{
    private const SVG = '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" width="9" height="9"><rect width="9" height="9"/></svg>';

    protected function tearDown(): void
    {
        $this->app->query("UPDATE roles SET size_limit = '150 MB' WHERE id = 1");
        $this->setting('website_logo', '');
        $this->setting('website_favicon', '');
        array_map('unlink', glob($this->app->path('uploads/settings/*.{svg,png,ico}'), GLOB_BRACE));

        parent::tearDown();
    }

    private function api(string $name, string $content): Response
    {
        return $this->guest()->post('api/upload', ['file' => new CURLStringFile($content, $name)], ['X-API-KEY: key-bob']);
    }

    public function testSvgAndXmlAreStillSupported(): void
    {
        $bob = $this->loggedInUser('bob');
        $formats = $this->guest()->get('supported.php')->body;

        foreach (['image.svg' => self::SVG, 'data.xml' => '<?xml version="1.0"?><data><row>1</row></data>'] as $name => $content) {
            self::assertStringContainsString(pathinfo($name, PATHINFO_EXTENSION), strtolower($formats));
            self::assertSame(200, $bob->upload($name, $content)->status, $name);
            self::assertSame(201, $this->api($name, $content)->status, $name);
        }
    }

    /**
     * The page said that the image was saved, but nothing was stored
     */
    public function testLogoAndFaviconCanBeUploaded(): void
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $ico = pack('vvv', 0, 1, 1) . pack('CCCCvvVV', 1, 1, 0, 0, 1, 32, strlen($png), 22) . $png;
        $admin = $this->admin();
        $save = fn($key, $name, $content) => $admin->submit('admin/settings/actions/edit.php', [$key => new CURLStringFile($content, $name)], 'admin/settings/view.php')->location;
        $value = fn($key) => $this->app->value('SELECT setting_value FROM settings WHERE setting_key = ?', [$key]);

        foreach ([['website_logo', 'logo.svg', self::SVG], ['website_logo', 'logo.png', $png], ['website_favicon', 'icon.ico', $ico]] as [$key, $name, $content]) {
            self::assertStringContainsString('msg=settings_updated', $save($key, $name, $content), $name);
            self::assertStringStartsWith("{$this->app->url}/uploads/settings/", $value($key));
            self::assertSame($content, $this->guest()->get(substr($value($key), strlen($this->app->url) + 1))->body, $name);
        }

        self::assertStringContainsString($value('website_logo'), $this->guest()->get('login.php')->body);
        $before = $value('website_logo');

        foreach (['logo.php' => '<?php echo 1;', 'logo.txt' => 'text', 'logo.png' => 'text', 'empty.png' => ''] as $name => $content) {
            self::assertStringContainsString('msg=image_failed', $save('website_logo', $name, $content), $name);
        }

        self::assertSame($before, $value('website_logo'));
    }

    public function testApiUsesTheLimitOfTheRole(): void
    {
        $this->createUser('bob');
        $content = str_repeat("Some text\n", 200);

        foreach (['1 KB' => 400, '1.5 KB' => 400, '2.5 KB' => 201] as $limit => $status) {
            $this->app->query('UPDATE roles SET size_limit = ? WHERE id = 1', [$limit]);
            self::assertSame($status, $this->api('a.txt', $content)->status, $limit);
        }
    }

    public function testApiLinksWork(): void
    {
        $this->createUser('bob');
        $file = $this->api('a.txt', 'some text');

        self::assertStringContainsString('/uploads/' . $file->json('user_id') . '/', $file->json('directlink'));
        self::assertStringStartsWith('https://quickchart.io/qr?text=http', $file->json('qrcode'));
        self::assertSame('some text', $this->guest()->get(substr($file->json('directlink'), strlen($this->app->url) + 1))->body);
    }

    public function testNamesWithAnApostrophe(): void
    {
        $bob = $this->loggedInUser('bob');
        $name = "Bob's notes.txt";
        $response = $bob->upload($name, 'some text');

        self::assertSame(200, $response->status);
        self::assertSame($name, $response->json('filename'));

        foreach (['profile/my_files.php', 'download.php?file_id=' . $response->json('file_id'), 'edit.php?file_id=' . $response->json('file_id')] as $page) {
            $body = $bob->get($page)->body;
            self::assertStringContainsString('Bob&#039;s notes.txt', $body, $page);
            self::assertStringNotContainsString($name, $body, $page);
        }
    }

    /**
     * The library must not mix up a broken disk with a file that is not allowed. The upload
     * page tries again in the first case and deletes the file in the second one
     */
    public function testProblemsOfTheServerAreNotTheFaultOfTheFile(): void
    {
        require_once $this->app->path('vendor/autoload.php');
        $is_rejected = fn($code) => \Uploady\Uploader::isRejected((new \Farisc0de\PhpFileUploading\UploadResult())->setSuccess(false)->setErrorCode($code));

        self::assertTrue($is_rejected(\Farisc0de\PhpFileUploading\Exception\ValidationException::CODE_VIRUS_DETECTED));
        self::assertFalse($is_rejected(\Farisc0de\PhpFileUploading\Exception\StorageException::CODE_WRITE_FAILED));
        self::assertFalse($is_rejected(\Farisc0de\PhpFileUploading\Exception\ValidationException::CODE_SCAN_FAILED));
        self::assertFalse($is_rejected(null));
    }
}
