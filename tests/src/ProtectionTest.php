<?php

namespace Uploady\Tests;

use CURLStringFile;
use Uploady\Tests\Support\Browser;
use Uploady\Tests\Support\Response;
use Uploady\Tests\Support\TestCase;

/**
 * Files with a password and blocked files
 */
final class ProtectionTest extends TestCase
{
    private const SECRET = 'S3cret & "x"';

    private Browser $bob;
    private Response $file;
    private string $id;

    protected function setUp(): void
    {
        parent::setUp();

        // The first request after the installation creates the table
        $this->guest()->get('login.php');
        $this->app->query('DELETE FROM blocked_files');
        $this->bob = $this->loggedInUser('bob');
        $this->file = $this->bob->upload('plan.txt', 'top secret');
        $this->id = $this->file->json('file_id');
    }

    private function setPassword(string $password = self::SECRET, array $fields = []): string
    {
        return $this->bob->submit(
            'actions/update_file.php?action=password',
            ['file_id' => $this->id, 'password' => $password] + $fields,
            "edit.php?file_id={$this->id}"
        )->location;
    }

    private function unlock(Browser $browser, string $password, array $headers = []): Response
    {
        $token = $browser->token("download.php?file_id={$this->id}");

        return $browser->post("download.php?file_id={$this->id}", ['csrf' => $token, 'password' => $password], $headers);
    }

    /**
     * All addresses that send the content of the file
     */
    private function links(): array
    {
        return [
            ltrim(parse_url($this->file->json('directlink'), PHP_URL_PATH), '/'),
            "file.php?id={$this->id}",
            "file.php?id={$this->id}&download=1",
        ];
    }

    private function assertContent(bool $is_sent, Browser $browser, string $message = ''): void
    {
        foreach ($this->links() as $link) {
            foreach ([[], ['Range: bytes=4-'], ['If-None-Match: "x"']] as $headers) {
                $response = $browser->get($link, $headers);
                self::assertSame($is_sent, str_contains($response->body, 'secret'), "{$message} {$link}");
                self::assertSame($is_sent, in_array($response->status, [200, 206], true), "{$message} {$link}");
            }
        }
    }

    private function block(string $id, string $action = 'block', ?Browser $admin = null): string
    {
        return ($admin ?? $this->admin())->submit('admin/files/actions/block.php', [$action => $id], 'admin/files/view.php')->location;
    }

    public function testFileCanOnlyBeOpenedWithItsPassword(): void
    {
        self::assertStringContainsString('msg=password_saved', $this->setPassword());

        $guest = $this->guest();
        $this->assertContent(false, $guest, 'without a password');
        $this->assertContent(false, $this->loggedInUser('eve'), 'another user');

        self::assertStringContainsString('alert-danger', $this->unlock($guest, 'wrong password')->body);
        $this->assertContent(false, $guest, 'wrong password');

        self::assertStringContainsString("download.php?file_id={$this->id}", $this->unlock($guest, self::SECRET)->location);
        $this->assertContent(true, $guest, 'right password');
        self::assertStringContainsString('plan.txt', $guest->get("download.php?file_id={$this->id}")->body);

        $this->assertContent(false, $this->guest(), 'the next visitor');
        $this->assertContent(true, $this->loggedIn('bob'), 'the owner');
        $this->assertContent(true, $this->admin(), 'an admin');
    }

    public function testNothingAboutAFileWithAPasswordIsShown(): void
    {
        $this->setPassword();

        foreach (["download.php?file_id={$this->id}", "reportabuse.php?file_id={$this->id}", "api/list/{$this->id}"] as $page) {
            $body = $this->guest()->get($page)->body;
            self::assertStringNotContainsString('plan', $body, $page);
            self::assertStringNotContainsString($this->file->json('hash'), $body, $page);
        }

        self::assertSame(403, $this->guest()->get("api/list/{$this->id}")->status);
    }

    public function testPasswordIsStoredAsAHash(): void
    {
        $this->setPassword();
        $settings = $this->app->value('SELECT file_settings FROM files');

        self::assertStringNotContainsString('S3cret', $settings);
        self::assertTrue(password_verify(self::SECRET, json_decode($settings, true)['password']));
    }

    public function testNewPasswordLocksTheFileAgain(): void
    {
        $this->setPassword();
        $guest = $this->guest();
        $this->unlock($guest, self::SECRET);

        $this->setPassword('another one');
        $this->assertContent(false, $guest);

        self::assertStringContainsString('msg=password_removed', $this->setPassword('', ['remove' => 1]));
        $this->assertContent(true, $this->guest());
    }

    public function testInvalidPasswordsAreRejected(): void
    {
        foreach (['', '12345', str_repeat('a', 73)] as $password) {
            self::assertStringContainsString('msg=password_length', $this->setPassword($password));
        }

        $this->assertContent(true, $this->guest());
    }

    public function testOtherSettingsKeepThePassword(): void
    {
        $this->setPassword();
        $this->bob->submit('actions/update_file.php?action=delete_settings', ['file_id' => $this->id, 'days' => 5, 'downloads' => 3], "edit.php?file_id={$this->id}");
        $this->assertContent(false, $this->guest());

        // Counting the last download changes the settings too
        $this->app->query('UPDATE files SET downloads = 2');
        $guest = $this->guest();
        $this->unlock($guest, self::SECRET);
        $guest->get("file.php?id={$this->id}&download=1");
        $settings = json_decode($this->app->value('SELECT file_settings FROM files'), true);
        self::assertSame(['days' => 5, 'downloads' => 3], $settings['delete_at']);
        self::assertArrayHasKey('password', $settings);
        self::assertArrayHasKey('limit_reached_at', $settings);
    }

    public function testOnlyTheOwnerCanChangeThePassword(): void
    {
        $this->setPassword();
        $eve = $this->loggedInUser('eve');
        $before = $this->app->value('SELECT file_settings FROM files');

        foreach (['password' => ['remove' => 1], 'delete_settings' => ['days' => 1, 'downloads' => 1]] as $action => $fields) {
            $eve->submit("actions/update_file.php?action={$action}", ['file_id' => $this->id, 'user_id' => hash('sha256', 'bob')] + $fields, 'index.php');
        }

        $this->bob->post('actions/update_file.php?action=password', ['csrf' => 'wrong', 'file_id' => $this->id, 'remove' => 1]);
        self::assertSame($before, $this->app->value('SELECT file_settings FROM files'));
    }

    public function testGuessesAreLimited(): void
    {
        $this->setPassword();

        for ($i = 0; $i < 10; $i++) {
            self::assertStringContainsString('The password is wrong', $this->unlock($this->guest(), "guess {$i}")->body);
        }

        // Also with the right password, or an attacker could go on
        self::assertStringContainsString('Too many wrong passwords', $this->unlock($this->guest(), self::SECRET)->body);

        // Another visitor is not affected
        self::assertSame('', $this->unlock($this->guest(), self::SECRET, ['X-Forwarded-For: 192.0.2.7'])->body);

        $this->app->query('UPDATE rate_limits SET expires_at = ?', [time()]);
        self::assertSame('', $this->unlock($this->guest(), self::SECRET)->body);
    }

    public function testGuessesFromManyAddressesAreLimited(): void
    {
        $this->setPassword();
        $this->unlock($this->guest(), 'wrong', ['X-Forwarded-For: 192.0.2.1']);
        $this->app->query('UPDATE rate_limits SET hits = 100 WHERE id = ?', [hash('sha256', "password_file|{$this->id}")]);

        self::assertStringContainsString('Too many wrong passwords', $this->unlock($this->guest(), self::SECRET, ['X-Forwarded-For: 192.0.2.99'])->body);
    }

    public function testBlockedFileCanOnlyBeOpenedByAdmins(): void
    {
        $visitor = $this->guest();
        $visitor->get($this->links()[2]);
        self::assertStringContainsString('msg=file_blocked', $this->block($this->id));

        $this->assertContent(false, $this->guest(), 'a visitor');
        $this->assertContent(false, $visitor, 'a visitor with a part of the file');
        $this->assertContent(false, $this->bob, 'the owner');
        $this->assertContent(true, $this->admin(), 'an admin');

        self::assertSame(404, $this->guest()->get("api/list/{$this->id}")->status);
        self::assertStringNotContainsString('plan.txt', $this->guest()->get("download.php?file_id={$this->id}")->body);
        self::assertStringNotContainsString('blocked', $this->guest()->get("download.php?file_id={$this->id}")->body);
        self::assertStringContainsString('An administrator blocked this file', $this->bob->get("download.php?file_id={$this->id}")->body);
        self::assertSame(403, $this->bob->get("edit.php?file_id={$this->id}")->status);
        self::assertStringContainsString('tag-danger', $this->bob->get('profile/my_files.php')->body);

        $this->block($this->id, 'unblock');
        $this->assertContent(true, $this->guest(), 'unblocked');
    }

    public function testBlockedContentCannotBeUploadedAgain(): void
    {
        $eve = $this->loggedInUser('eve');
        $copy = $eve->upload('copy.txt', 'top secret')->json('file_id');
        $this->block($this->id);

        self::assertSame(404, $this->guest()->get("download.php?file_id={$copy}")->status, 'Copies are blocked too');

        // Deleting the file does not lift the ban
        $this->bob->submit('profile/actions/delete.php', ['fileid' => [$this->id]], 'profile/my_files.php');
        $response = $eve->upload('other name.txt', 'top secret');
        self::assertSame(400, $response->status);
        self::assertStringContainsString('blocked', $response->json('error'));
        self::assertSame(200, $eve->upload('fine.txt', 'something else')->status);

        $key = $this->user('eve', 'api_key');
        $response = $this->guest()->post('api/upload', ['file' => new CURLStringFile('top secret', 'api.txt', 'text/plain')], ["X-API-KEY: {$key}"]);
        self::assertStringContainsString('blocked', $response->body);
        self::assertSame(2, $this->countFiles());

        $admin = $this->admin();
        self::assertStringContainsString('plan.txt', $admin->get('admin/files/blocked.php')->body);
        $admin->submit('admin/files/actions/unblock.php', ['hash' => $this->file->json('hash')], 'admin/files/blocked.php');
        self::assertSame(200, $eve->upload('again.txt', 'top secret')->status);
        self::assertSame(200, $this->guest()->get("download.php?file_id={$copy}")->status);
    }

    public function testEditedImageCannotHaveBlockedContent(): void
    {
        $gif = fn(string $end) => hex2bin('47494638396101000100800000000000ffffff21f90401000000002c00000000010001000002024401003b') . $end;
        $image = $this->bob->upload('image.gif', $gif('one'));
        $save = fn(string $content) => $this->bob->post('actions/update_file.php?action=edit_image', [
            'csrf' => $this->bob->token('index.php'), 'file' => new CURLStringFile($content, $image->json('filehash'), 'image/gif'),
        ]);

        self::assertSame(200, $save($gif('two'))->status);
        $data = json_decode($this->app->value('SELECT file_data FROM files WHERE file_id = ?', [$image->json('file_id')]), true);
        self::assertSame(hash('sha256', $gif('two')), $data['hash'], 'The checksum belongs to the new image');

        $this->block($image->json('file_id'));
        self::assertSame(400, $save($gif('three'))->status, 'A blocked file cannot be changed');

        $other = $this->bob->upload('other.gif', $gif('four'));
        self::assertSame(400, $this->bob->post('actions/update_file.php?action=edit_image', [
            'csrf' => $this->bob->token('index.php'), 'file' => new CURLStringFile($gif('two'), $other->json('filehash'), 'image/gif'),
        ])->status, 'Another file cannot become a copy of it');
    }

    public function testSeveralFilesCanBeBlockedAtOnce(): void
    {
        $second = $this->bob->upload('second.txt', 'two')->json('file_id');
        $third = $this->bob->upload('third.txt', 'three')->json('file_id');

        $this->admin()->submit('admin/files/actions/block.php', ['block' => '', 'fileid' => [$this->id, $second]], 'admin/files/view.php');
        self::assertSame(200, $this->guest()->get("download.php?file_id={$third}")->status);
        self::assertSame(2, (int) $this->app->value('SELECT COUNT(*) FROM files WHERE is_banned = 1'));

        // The button of a row ignores the selected rows
        $this->admin()->submit('admin/files/actions/block.php', ['unblock' => $second, 'fileid' => [$this->id, $third]], 'admin/files/view.php');
        self::assertSame($this->id, $this->app->value('SELECT file_id FROM files WHERE is_banned = 1'));

        $names = fn(string $query) => substr_count($this->admin()->get("admin/files/view.php?{$query}")->body, 'name="fileid[]"');
        self::assertSame(1, $names('status=blocked'));
        self::assertSame(1, $names("search={$this->id}"));
        self::assertSame(0, $names('status=protected'));
        $this->bob->submit('actions/update_file.php?action=password', ['file_id' => $second, 'password' => 'secret'], "edit.php?file_id={$second}");
        self::assertSame(1, $names('status=protected'));
    }

    public function testBlockingNeedsAnAdminAndAToken(): void
    {
        $this->bob->submit('admin/files/actions/block.php', ['block' => $this->id], 'index.php');
        $this->admin()->post('admin/files/actions/block.php', ['csrf' => 'wrong', 'block' => $this->id]);
        $this->admin()->post('admin/files/actions/unblock.php', ['csrf' => 'wrong', 'hash' => $this->file->json('hash')]);

        self::assertSame(0, (int) $this->app->value('SELECT COUNT(*) FROM files WHERE is_banned = 1'));
        $this->assertContent(true, $this->guest());
    }

    public function testReportLinksToTheFileInTheAdminPanel(): void
    {
        $guest = $this->guest();
        $guest->post('actions/reportabuse.php', [
            'csrf' => $guest->token("reportabuse.php?file_id={$this->id}"), 'fileid' => $this->id,
            'emailaddress' => 'someone@example.com', 'abusetype' => 'illegal', 'fileabusenote' => 'Bad', 'website' => '',
        ]);

        self::assertStringContainsString("{$this->app->url}/admin/files/view.php?search={$this->id}", $this->app->mails()[0]);
    }

    public function testUpgradeAddsTheTableForBlockedFiles(): void
    {
        $this->app->query('DROP TABLE blocked_files');
        self::assertSame(200, $this->bob->upload('new.txt', 'new')->status, 'Uploads still work without the table');

        $this->app->query("UPDATE settings SET setting_value = '3' WHERE setting_key = 'db_version'");
        $this->app->query('ALTER TABLE files DROP COLUMN is_banned');
        $this->guest()->get('login.php');

        self::assertStringContainsString('msg=file_blocked', $this->block($this->id));
        $this->assertContent(false, $this->guest());
    }
}
