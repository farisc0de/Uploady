<?php

namespace Uploady\Tests;

use CURLStringFile;
use Uploady\Tests\Support\Browser;
use Uploady\Tests\Support\TestCase;

/**
 * Short links and the preview of PDF files
 */
final class ShortLinkTest extends TestCase
{
    private const PDF = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Count 1/Kids[3 0 R]>>endobj\n3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 200 200]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF";

    protected function setUp(): void
    {
        parent::setUp();

        // The first request after the installation adds the column
        $this->guest()->get('login.php');
    }

    private function open(string $link, ?Browser $browser = null): string
    {
        return ($browser ?? $this->guest())->get($link)->location;
    }

    public function testUploadReturnsAShortLink(): void
    {
        $upload = $this->loggedInUser('bob')->upload();
        $link = $upload->json('shortlink');

        self::assertMatchesRegularExpression('#^' . preg_quote($this->app->url) . '/\?f=[a-zA-Z0-9]{10}$#', $link);
        self::assertStringContainsString('download.php?file_id=' . $upload->json('file_id'), $this->open($link));
        self::assertStringContainsString($upload->json('file_id'), $upload->json('downloadlink'), 'Programs can still use the long link');
    }

    public function testLinkWorksForGuestsIfUploadsNeedAnAccount(): void
    {
        $link = $this->loggedInUser('bob')->upload()->json('shortlink');
        $this->setting('public_upload', '0');

        self::assertSame(200, $this->guest()->get($this->open($link))->status);
    }

    public function testEveryPageShowsTheSameShortLink(): void
    {
        $bob = $this->loggedInUser('bob');
        $upload = $bob->upload();
        $link = $upload->json('shortlink');
        $id = $upload->json('file_id');

        foreach (['index.php', 'profile/my_files.php', "download.php?file_id={$id}", "edit.php?file_id={$id}"] as $page) {
            self::assertStringContainsString("\"{$link}\"", $bob->get($page)->body, $page);
        }

        self::assertSame($link, $this->guest()->get("api/list/{$id}")->json('shortlink'));
    }

    public function testFilesFromOlderVersionsGetALink(): void
    {
        $bob = $this->loggedInUser('bob');
        $id = $bob->upload()->json('file_id');
        $this->app->query('ALTER TABLE files DROP COLUMN short_code');
        $this->app->query("UPDATE settings SET setting_value = '8' WHERE setting_key = 'db_version'");

        $bob->get('profile/my_files.php');
        $code = $this->app->value('SELECT short_code FROM files WHERE file_id = ?', [$id]);

        self::assertSame(10, strlen($code));
        self::assertStringContainsString($id, $this->open("?f={$code}"));
        $bob->get("edit.php?file_id={$id}");
        self::assertSame($code, $this->app->value('SELECT short_code FROM files WHERE file_id = ?', [$id]), 'The link stays the same');
    }

    public function testCapitalLettersMatter(): void
    {
        $bob = $this->loggedInUser('bob');
        $ids = [$bob->upload('1.txt', 'one')->json('file_id'), $bob->upload('2.txt', 'two')->json('file_id')];
        $this->app->query("UPDATE files SET short_code = 'abcdefghij' WHERE file_id = ?", [$ids[0]]);
        $this->app->query("UPDATE files SET short_code = 'ABCDEFGHIJ' WHERE file_id = ?", [$ids[1]]);

        self::assertStringContainsString($ids[0], $this->open('?f=abcdefghij'));
        self::assertStringContainsString($ids[1], $this->open('?f=ABCDEFGHIJ'));
        self::assertStringNotContainsString($ids[0], $this->open('?f=Abcdefghij'));
    }

    public function testUnknownCodesShowTheUsualMessage(): void
    {
        $this->loggedInUser('bob')->upload();

        foreach (['?f=', '?f=abcdefghij', '?f=%25%25%25%25%25%25%25%25%25%25', '?f[]=a', '?f=../../config', '?f=' . str_repeat('a', 5000)] as $link) {
            $page = $this->guest()->get($this->open($link));
            self::assertSame(404, $page->status, substr($link, 0, 40));
            self::assertStringContainsString('This file is not available', $page->body);
        }
    }

    public function testLinkFollowsTheRulesOfTheFile(): void
    {
        $bob = $this->loggedInUser('bob');
        $upload = $bob->upload('secret plan.txt');
        $id = $upload->json('file_id');
        $bob->submit('actions/update_file.php?action=password', ['file_id' => $id, 'password' => 'secret123'], "edit.php?file_id={$id}");

        $page = $this->guest()->get($this->open($upload->json('shortlink')));
        self::assertStringNotContainsString('secret plan', $page->body);
        self::assertSame(403, $this->guest()->get("api/list/{$id}")->status);

        $this->app->query('UPDATE files SET is_banned = 1');
        self::assertSame(404, $this->guest()->get($this->open($upload->json('shortlink')))->status);

        $bob->submit('actions/delete_file.php', ['file_id' => $id], 'index.php');
        self::assertSame(404, $this->guest()->get($this->open($upload->json('shortlink')))->status);
    }

    public function testMaintenanceModeAlsoClosesShortLinks(): void
    {
        $link = $this->loggedInUser('bob')->upload()->json('shortlink');
        $this->setting('maintenance_mode', '1');

        self::assertSame('maintenance.php', $this->open($link));
    }

    public function testApiReturnsAShortLink(): void
    {
        $this->createUser('bob');
        $response = $this->guest()->post('api/upload', ['file' => new CURLStringFile('content', 'a.txt', 'text/plain')], ['X-API-KEY: ' . $this->user('bob', 'api_key')]);

        self::assertStringContainsString($response->json('file_id'), $this->open($response->json('shortlink')));
    }

    public function testPdfHasAPreview(): void
    {
        $bob = $this->loggedInUser('bob');
        $id = $bob->upload('report.pdf', self::PDF, 'application/pdf')->json('file_id');

        $page = $this->guest()->get("download.php?file_id={$id}")->body;
        self::assertStringContainsString("data-pdf=\"{$this->app->url}/file.php?id={$id}\"", $page);

        $file = $this->guest()->get("file.php?id={$id}");
        self::assertSame(200, $file->status);
        self::assertStringStartsWith('%PDF', $file->body);

        // Showing the preview is not a download, so a limited file has none
        self::assertSame(0, (int) $this->app->value('SELECT downloads FROM files'));
        $bob->submit('actions/update_file.php?action=delete_settings', ['file_id' => $id, 'days' => 0, 'downloads' => 3], "edit.php?file_id={$id}");
        self::assertStringNotContainsString('data-pdf', $this->guest()->get("download.php?file_id={$id}")->body);
    }

    public function testFilesOfTheApiHaveAPreview(): void
    {
        $this->createUser('bob');
        $id = $this->guest()->post('api/upload', ['file' => new CURLStringFile(self::PDF, 'a.pdf', 'application/pdf')], ['X-API-KEY: ' . $this->user('bob', 'api_key')])->json('file_id');

        self::assertStringContainsString('data-pdf', $this->guest()->get("download.php?file_id={$id}")->body);
    }
}
