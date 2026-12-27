<?php

namespace Uploady\Tests;

use CURLStringFile;
use Uploady\Tests\Support\Browser;
use Uploady\Tests\Support\TestCase;

/**
 * Expired files are deleted without a visitor who opens them, and roles have a longest time
 */
final class CleanupTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Creates the settings and stores the timezone of the website
        $this->guest()->get('login.php');
        $this->guest()->get('login.php');
        $this->setLastRun(time());
    }

    protected function tearDown(): void
    {
        $this->setLastRun(time());
        $this->app->query('UPDATE roles SET max_days = 0');

        parent::tearDown();
    }

    private function setLastRun(int $time): void
    {
        $this->app->query("UPDATE settings SET setting_value = ? WHERE setting_key = 'last_cleanup'", [$time]);
    }

    private function lastRun(): int
    {
        return (int) $this->app->value("SELECT setting_value FROM settings WHERE setting_key = 'last_cleanup'");
    }

    /**
     * Change the age and the settings of a file
     */
    private function age(string $id, float $days, array $settings): void
    {
        $this->app->query('UPDATE files SET uploaded_at = ?, file_settings = ? WHERE file_id = ?', [
            gmdate('Y-m-d H:i:s', time() - (int) ($days * 86400)), json_encode($settings), $id,
        ]);
    }

    /**
     * @return array<string, string> name => id
     */
    private function addFiles(Browser $browser): array
    {
        $files = [
            'over.txt' => [3.01, ['delete_at' => ['downloads' => 0, 'days' => 3]]],
            'text.txt' => [3.01, ['delete_at' => ['downloads' => '0', 'days' => '3']]],
            'limit.txt' => [2, ['limit_reached_at' => time() - 90000, 'delete_at' => ['downloads' => 1, 'days' => 0]]],
            'both.txt' => [2, ['limit_reached_at' => time() - 90000, 'delete_at' => ['downloads' => 1, 'days' => 9]]],
            'soon.txt' => [2.99, ['delete_at' => ['downloads' => 0, 'days' => 3]]],
            'never.txt' => [900, ['delete_at' => ['downloads' => 0, 'days' => 0]]],
            'fresh limit.txt' => [2, ['limit_reached_at' => time() - 3600, 'delete_at' => ['downloads' => 1, 'days' => 0]]],
            'huge.txt' => [900, ['delete_at' => ['downloads' => 0, 'days' => 9999999999]]],
            'broken.txt' => [900, ['delete_at' => ['days' => null]]],
        ];
        $ids = [];

        foreach ($files as $name => [$days, $settings]) {
            $ids[$name] = $browser->upload($name, $name)->json('file_id');
            $this->age($ids[$name], $days, $settings);
        }

        return $ids;
    }

    private function names(): array
    {
        return array_column($this->app->query('SELECT filename FROM files ORDER BY id'), 'filename');
    }

    private const KEPT = ['soon.txt', 'never.txt', 'fresh limit.txt', 'huge.txt', 'broken.txt'];

    /**
     * @return array{int, string, string}
     */
    private function runScript(string $timezone = 'UTC'): array
    {
        $setting = fn(string $name, string $default) => getenv("UPLOADY_TEST_DB_{$name}") === false ? $default : getenv("UPLOADY_TEST_DB_{$name}");
        $process = proc_open(
            [PHP_BINARY, '-d', 'display_errors=0', '-d', 'log_errors=0', '-d', "date.timezone={$timezone}", $this->app->path('bin/delete-expired-files.php')],
            [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
            $pipes,
            sys_get_temp_dir(),
            [
                'UPLOADY_DB_HOST' => $setting('HOST', '127.0.0.1'), 'UPLOADY_DB_USER' => $setting('USER', 'root'),
                'UPLOADY_DB_PASS' => $setting('PASS', ''), 'UPLOADY_DB_NAME' => $this->app->value('SELECT DATABASE()'),
                'UPLOADY_SITE_URL' => $this->app->url,
            ] + getenv()
        );
        [$out, $error] = [stream_get_contents($pipes[1]), stream_get_contents($pipes[2])];

        return [proc_close($process), trim($out), trim($error)];
    }

    public function testVisitorsStartTheCleanup(): void
    {
        $this->addFiles($this->loggedInUser('bob'));
        $this->guest()->get('login.php');
        self::assertCount(9, $this->names(), 'It is not time yet');

        $this->setLastRun(time() - 3601);
        self::assertSame(200, $this->guest()->get('login.php')->status);
        // The server only takes the next request after the work is done
        $this->guest()->get('login.php');

        self::assertSame(self::KEPT, $this->names());
        self::assertCount(5, $this->filesOnDisk('bob'));
        self::assertGreaterThan(time() - 60, $this->lastRun());
    }

    public function testVisitorsOnlyDeleteSomeFilesAtOnce(): void
    {
        $id = $this->loggedInUser('bob')->upload()->json('file_id');
        $this->age($id, 5, ['delete_at' => ['downloads' => 0, 'days' => 3]]);

        for ($i = 0; $i < 60; $i++) {
            $this->app->query('INSERT INTO files (file_id, user_id, file_data, file_settings, user_data, uploaded_at)
                SELECT ?, user_id, ?, file_settings, user_data, uploaded_at FROM files WHERE file_id = ?', [hash('sha256', "{$i}"), '{"filename":"x","filehash":"x.txt"}', $id]);
        }

        $this->setLastRun(0);
        $this->guest()->get('login.php');
        $this->guest()->get('login.php');

        self::assertSame(11, $this->countFiles());
        self::assertLessThan(time() - 3000, $this->lastRun(), 'The next run is soon');
    }

    public function testScriptDeletesAllExpiredFiles(): void
    {
        $this->addFiles($this->loggedInUser('bob'));
        $this->setting('maintenance_mode', '1');

        self::assertSame([0, 'Deleted expired files: 4'], array_slice($this->runScript(), 0, 2));
        self::assertSame(self::KEPT, $this->names());
        self::assertCount(5, $this->filesOnDisk('bob'));
        self::assertSame([0, 'Deleted expired files: 0'], array_slice($this->runScript(), 0, 2));
    }

    /**
     * The command line often has another php.ini. In this timezone, the file is 3 days old
     */
    public function testScriptUsesTheTimezoneOfTheWebsite(): void
    {
        $id = $this->loggedInUser('bob')->upload()->json('file_id');
        $this->age($id, 2.8, ['delete_at' => ['downloads' => 0, 'days' => 3]]);

        self::assertSame('Deleted expired files: 0', $this->runScript('Pacific/Kiritimati')[1]);
        self::assertSame(1, $this->countFiles());

        $this->app->query("UPDATE settings SET setting_value = '' WHERE setting_key = 'php_timezone'");
        [$code, , $error] = $this->runScript();
        self::assertSame(1, $code);
        self::assertStringContainsString('timezone', $error);
    }

    public function testScriptCannotBeOpenedInTheBrowser(): void
    {
        self::assertSame(404, $this->guest()->get('bin/delete-expired-files.php')->status);
    }

    private function expiryDays(string $id): int
    {
        return json_decode($this->app->value('SELECT file_settings FROM files WHERE file_id = ?', [$id]), true)['delete_at']['days'];
    }

    private function saveExpiry(Browser $browser, string $id, mixed $days): string
    {
        return $browser->submit('actions/update_file.php?action=delete_settings', ['file_id' => $id, 'days' => $days, 'downloads' => 0], 'index.php')->location;
    }

    public function testNewFilesGetTheLimitOfTheRole(): void
    {
        $this->setting('public_upload', '1');
        $this->app->query('UPDATE roles SET max_days = 7 WHERE id = 2');
        $this->app->query('UPDATE roles SET max_days = 30 WHERE id = 1');
        $guest = $this->guest();
        $bob = $this->loggedInUser('bob');

        self::assertStringContainsString('Automatic deletion after 7 day', $guest->get('index.php')->body);
        self::assertStringContainsString('Automatic deletion after 30 day', $bob->get('index.php')->body);
        self::assertSame(7, $this->expiryDays($guest->upload()->json('file_id')));
        self::assertSame(30, $this->expiryDays($bob->upload()->json('file_id')));

        $response = $this->guest()->post('api/upload', ['file' => new CURLStringFile('api', 'a.txt', 'text/plain')], ['X-API-KEY: ' . $this->user('bob', 'api_key')]);
        self::assertSame(30, $this->expiryDays($response->json('file_id')));

        $admin = $this->admin();
        self::assertStringNotContainsString('Automatic deletion after', $admin->get('index.php')->body);
        self::assertSame(0, $this->expiryDays($admin->upload()->json('file_id')));
    }

    public function testOwnersCannotKeepAFileLonger(): void
    {
        $bob = $this->loggedInUser('bob');
        $old = $bob->upload('old.txt', 'old')->json('file_id');
        $this->app->query('UPDATE roles SET max_days = 7 WHERE id = 1');
        $new = $bob->upload('new.txt', 'new')->json('file_id');

        foreach ([0, 8, -1, '', 'x', 99999] as $days) {
            self::assertStringContainsString('msg=expiry_too_long', $this->saveExpiry($bob, $new, $days), "{$days}");
            self::assertSame(7, $this->expiryDays($new));
        }

        $page = $bob->get("edit.php?file_id={$new}&msg=expiry_too_long")->body;
        self::assertStringContainsString('between 1 and 7 days', $page);
        self::assertMatchesRegularExpression('/<input[^>]*name="days"[^>]*min="1"[^>]*max="7"/', $page);

        self::assertStringContainsString('msg=file_settings_saved', $this->saveExpiry($bob, $new, 2));
        self::assertStringContainsString('msg=file_settings_saved', $this->saveExpiry($bob, $new, 7), 'Up to the limit again');

        // Files from before the limit keep what they have
        self::assertSame(0, $this->expiryDays($old));
        self::assertStringContainsString('msg=file_settings_saved', $this->saveExpiry($bob, $old, 0));
        $this->app->query('UPDATE roles SET max_days = 3 WHERE id = 1');
        self::assertStringContainsString('msg=file_settings_saved', $this->saveExpiry($bob, $new, 7));
        self::assertStringContainsString('msg=expiry_too_long', $this->saveExpiry($bob, $new, 8));
    }

    public function testAdminCanSetTheLimit(): void
    {
        $admin = $this->admin();
        $save = fn(array $fields) => $admin->submit('admin/roles/actions/update.php', $fields + ['id' => 2, 'role_name' => 'Guest', 'size_limit' => '10 MB'], 'admin/roles/edit.php?id=2')->location;
        $days = fn(string $role) => (int) $this->app->value('SELECT max_days FROM roles WHERE title = ?', [$role]);

        self::assertStringContainsString('msg=role_updated', $save(['max_days' => '7']));
        self::assertSame(7, $days('Guest'));
        self::assertStringContainsString('"max_days"', $this->app->value("SELECT changes FROM activity_log WHERE action = 'role_updated' ORDER BY id DESC LIMIT 1"));

        foreach (['-1', '1.5', 'x', '10000'] as $value) {
            self::assertStringContainsString('msg=invalid_days', $save(['max_days' => $value]), $value);
        }

        self::assertStringContainsString('whole number', $admin->get('admin/roles/view.php?msg=invalid_days')->body);
        $save([]);
        self::assertSame(7, $days('Guest'), 'It stays if the field is missing');
        $save(['max_days' => '']);
        self::assertSame(0, $days('Guest'));

        $admin->submit('admin/roles/new.php', ['role_name' => 'Short', 'size_limit' => '1 MB', 'max_days' => '2'], 'admin/roles/new.php');
        self::assertSame(2, $days('Short'));
        $this->app->query("DELETE FROM roles WHERE title = 'Short'");
    }
}
