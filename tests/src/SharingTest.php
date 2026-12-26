<?php

namespace Uploady\Tests;

use Uploady\Tests\Support\TestCase;

final class SharingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The first request after the installation adds the setting
        $this->guest()->get('login.php');
        $this->setting('sharing_status', '1');
    }

    protected function tearDown(): void
    {
        $this->setting('sharing_status', '1');

        parent::tearDown();
    }

    public function testShareButtonsUseTheShortLink(): void
    {
        $bob = $this->loggedInUser('bob');
        $upload = $bob->upload('my report.txt');
        $button = 'data-share="' . $upload->json('shortlink') . '" data-share-title="my report.txt"';

        foreach (['profile/my_files.php', "download.php?file_id={$upload->json('file_id')}", "edit.php?file_id={$upload->json('file_id')}"] as $page) {
            $body = $bob->get($page)->body;
            self::assertStringContainsString($button, $body, $page);
            self::assertSame(1, substr_count($body, 'id="share-dialog"'), $page);
        }

        self::assertStringContainsString($button, $this->guest()->get("download.php?file_id={$upload->json('file_id')}")->body);
        self::assertStringContainsString('data-share=""', $bob->get('index.php')->body, 'The button for new uploads');
        self::assertStringNotContainsString('share-dialog', $this->guest()->get('login.php')->body);
    }

    public function testSharingCanBeTurnedOff(): void
    {
        $bob = $this->loggedInUser('bob');
        $id = $bob->upload()->json('file_id');
        $admin = $this->admin();
        self::assertStringContainsString('name="sharing_status"', $admin->get('admin/settings/view.php')->body);
        $admin->submit('admin/settings/actions/edit.php', ['sharing_status' => 0], 'admin/settings/view.php');

        foreach (['index.php', 'profile/my_files.php', "download.php?file_id={$id}", "edit.php?file_id={$id}"] as $page) {
            $response = $bob->get($page);
            self::assertSame(200, $response->status);
            self::assertStringNotContainsString('data-share', $response->body, $page);
            self::assertStringNotContainsString('share-dialog', $response->body, $page);
        }
    }

    /**
     * The name is secret until somebody enters the password
     */
    public function testNameOfAProtectedFileIsNotShared(): void
    {
        $bob = $this->loggedInUser('bob');
        $id = $bob->upload('secret plan.txt')->json('file_id');
        $bob->submit('actions/update_file.php?action=password', ['file_id' => $id, 'password' => 'secret123'], "edit.php?file_id={$id}");

        foreach (['profile/my_files.php', "download.php?file_id={$id}", "edit.php?file_id={$id}"] as $page) {
            self::assertStringContainsString('data-share-title=""', $bob->get($page)->body, $page);
        }

        self::assertStringNotContainsString('data-share', $this->guest()->get("download.php?file_id={$id}")->body);
    }

    public function testBlockedFilesCannotBeShared(): void
    {
        $bob = $this->loggedInUser('bob');
        $bob->upload();
        $this->app->query('UPDATE files SET is_banned = 1');

        self::assertStringNotContainsString('data-share=', $bob->get('profile/my_files.php')->body);
    }

    public function testNameIsEscaped(): void
    {
        $bob = $this->loggedInUser('bob');
        $id = $bob->upload()->json('file_id');
        $data = json_decode($this->app->value('SELECT file_data FROM files'), true);
        $this->app->query('UPDATE files SET file_data = ?', [json_encode(['filename' => '" onclick="alert(1)'] + $data)]);

        self::assertStringNotContainsString('" onclick="alert(1)', $bob->get("download.php?file_id={$id}")->body);
    }

    public function testShareThisIsReplaced(): void
    {
        $id = $this->loggedInUser('bob')->upload()->json('file_id');
        $this->app->query("INSERT INTO settings (setting_key, setting_value) VALUES ('sharethis_status', '1'), ('sharethis_code', 'abc')");
        $this->app->query("DELETE FROM settings WHERE setting_key = 'sharing_status'");
        $this->app->query("UPDATE settings SET setting_value = '9' WHERE setting_key = 'db_version'");

        $body = $this->guest()->get("download.php?file_id={$id}")->body;

        self::assertStringContainsString('data-share=', $body);
        self::assertStringNotContainsString('sharethis', $body);
        self::assertSame(0, (int) $this->app->value("SELECT COUNT(*) FROM settings WHERE setting_key LIKE 'sharethis%'"));
        self::assertSame('1', $this->app->value("SELECT setting_value FROM settings WHERE setting_key = 'sharing_status'"));
    }
}
