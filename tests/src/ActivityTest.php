<?php

namespace Uploady\Tests;

use Uploady\ActivityLog;
use Uploady\Tests\Support\App;
use Uploady\Tests\Support\TestCase;

final class ActivityTest extends TestCase
{
    private const PAGE = 'admin/activity/view.php';

    protected function setUp(): void
    {
        parent::setUp();

        // The first request after the installation creates the table
        $this->guest()->get('login.php');
        $this->clear();
    }

    protected function tearDown(): void
    {
        $this->app->query("DELETE FROM pages WHERE slug = 'log-test'");
        $this->app->query("DELETE FROM roles WHERE title LIKE 'Log%'");
        $this->setting('log_days', '365');

        parent::tearDown();
    }

    private function clear(): void
    {
        $this->app->query('DELETE FROM activity_log');
    }

    /**
     * The entries as "action subject changes" without the login that comes before
     */
    private function entries(): array
    {
        return array_map(
            fn($row) => trim("{$row['action']} {$row['subject']} {$row['changes']}"),
            $this->app->query("SELECT * FROM activity_log WHERE action <> 'login_success' ORDER BY id")
        );
    }

    private function last(string $column): mixed
    {
        return $this->app->value("SELECT {$column} FROM activity_log ORDER BY id DESC LIMIT 1");
    }

    public function testLoginsAreRecorded(): void
    {
        $id = $this->createUser('bob');
        $this->guest()->login('bob');
        self::assertSame(['login_success', 'bob', (string) $id], [$this->last('action'), $this->last('username'), (string) $this->last('user_id')]);

        $this->guest()->login('bob', 'wrong-secret');
        self::assertSame(['login_failed', 'bob'], [$this->last('action'), $this->last('username')]);

        // People sometimes enter their password as the username
        $this->guest()->login('MyS3cretPassword', 'x');
        self::assertSame(['login_failed', ''], [$this->last('action'), $this->last('username')]);
        self::assertStringNotContainsString('cret', json_encode($this->app->query('SELECT * FROM activity_log')));

        $this->app->query("UPDATE users SET failed_login = 50, last_login = NOW() WHERE username = 'bob'");
        $this->guest()->login('bob');
        self::assertSame('login_locked', $this->last('action'));
    }

    public function testFailedLoginsCannotFillTheDatabase(): void
    {
        $this->guest()->login('nobody', 'x');
        $this->app->query('UPDATE rate_limits SET hits = 1000 WHERE id = ?', [hash('sha256', 'log_all|')]);
        $this->guest()->login('nobody', 'x');
        self::assertCount(1, $this->app->query('SELECT * FROM activity_log'));

        // Successful logins are always recorded
        $this->admin();
        self::assertSame('login_success', $this->last('action'));
    }

    public function testForgedAddressDoesNotHideTheRealOne(): void
    {
        $this->createUser('bob');
        $guest = $this->guest();
        $guest->post('login.php', ['csrf' => $guest->token('login.php'), 'username' => 'bob', 'password' => App::PASSWORD], ['X-Forwarded-For: 192.0.2.1']);

        self::assertSame('192.0.2.1 (127.0.0.1)', $this->last('ip_address'));
    }

    public function testAccountChangesAreRecorded(): void
    {
        $bob = $this->loggedInUser('bob');
        $save = fn(array $fields) => $bob->submit('profile/actions/update.php', $fields + [
            'id' => $this->user('bob', 'id'), 'username' => 'bob', 'email' => 'bob@example.com', 'password' => '', 'current_password' => App::PASSWORD
        ], 'profile/account.php');

        $save([]);
        self::assertSame([], $this->entries(), 'Nothing was changed');

        $save(['email' => 'new@example.com', 'password' => 'N3w-password']);
        self::assertSame(['account_updated  [["email","bob@example.com","new@example.com"],["password"]]'], $this->entries());

        $bob->submit('profile/actions/delete_me.php', ['delete_password' => 'N3w-password'], 'index.php');
        self::assertSame('account_deleted', $this->last('action'));
        self::assertSame('bob', $this->last('username'));
        self::assertStringContainsString('bob', $this->admin()->get(self::PAGE)->body, 'The name is still known');
    }

    public function testPasswordResetIsRecorded(): void
    {
        $this->createUser('bob', ['reset_hash' => hash('sha256', 'token'), 'created_at' => date('Y-m-d H:i:s')]);
        $this->guest()->post('reset.php?token=token', ['password' => 'N3w-password', 'confirmPassword' => 'N3w-password']);

        self::assertSame(['account_password_reset', 'bob'], [$this->last('action'), $this->last('username')]);
    }

    public function testUserAndRoleChangesAreRecorded(): void
    {
        $admin = $this->admin();
        $id = $this->createUser('bob');
        $update = fn(array $fields) => $admin->submit('admin/users/actions/update.php', $fields + [
            'id' => $id, 'username' => 'bob', 'email' => 'bob@example.com', 'password' => '', 'role' => 1, 'is_active' => 1
        ], "admin/users/edit.php?id={$id}");

        $update([]);
        self::assertSame([], $this->entries());

        $update(['role' => 3, 'password' => 'N3w-password']);
        $admin_role = $this->app->value('SELECT title FROM roles WHERE id = 3');
        $user_role = $this->app->value('SELECT title FROM roles WHERE id = 1');
        self::assertSame(['user_updated bob [["password"],["role","' . $user_role . '","' . $admin_role . '"]]'], $this->entries());

        $admin->submit('admin/users/actions/delete.php', ['userid' => [$id]], 'admin/users/view.php');
        self::assertSame(['user_deleted', 'bob', App::ADMIN], [$this->last('action'), $this->last('subject'), $this->last('username')]);

        $this->clear();
        $admin->submit('admin/roles/new.php', ['role_name' => 'Log role', 'size_limit' => '10 MB'], 'admin/roles/new.php');
        $role = $this->app->value("SELECT id FROM roles WHERE title = 'Log role'");
        $admin->submit('admin/roles/actions/update.php', ['id' => $role, 'role_name' => 'Log role', 'size_limit' => '20 MB'], "admin/roles/edit.php?id={$role}");
        $admin->submit('admin/roles/actions/delete.php', ['roleid' => [$role]], 'admin/roles/view.php');
        self::assertSame([
            'role_created Log role [["size_limit","10 MB"],["storage_limit",""],["max_days",""]]',
            'role_updated Log role [["size_limit","10 MB","20 MB"]]',
            'role_deleted Log role',
        ], $this->entries());
    }

    public function testFileActionsAreRecorded(): void
    {
        $bob = $this->loggedInUser('bob');
        $files = array_map(fn($name) => $bob->upload("{$name}.txt", $name)->json('file_id'), ['one', 'two', 'three']);
        $admin = $this->admin();

        $bob->submit('profile/actions/delete.php', ['fileid' => [$files[0]]], 'profile/my_files.php');
        $admin->submit('admin/files/actions/block.php', ['block' => $files[1]], 'admin/files/view.php');
        $admin->submit('admin/files/actions/block.php', ['unblock' => $files[1]], 'admin/files/view.php');
        $admin->submit('admin/files/actions/delete.php', ['fileid' => [$files[2]]], 'admin/files/view.php');

        self::assertSame([
            'file_deleted one.txt',
            'file_blocked two.txt [["owner","bob"]]',
            'file_unblocked two.txt [["owner","bob"]]',
            'file_deleted three.txt [["owner","bob"]]',
        ], $this->entries());
    }

    public function testDeletingOtherFilesIsNotRecorded(): void
    {
        $id = $this->loggedInUser('bob')->upload()->json('file_id');
        $eve = $this->loggedInUser('eve');
        $eve->submit('profile/actions/delete.php', ['fileid' => [$id]], 'index.php');
        $eve->submit('actions/delete_file.php', ['file_id' => $id], 'index.php');

        self::assertSame([], $this->entries());
    }

    public function testSettingsAreRecordedWithoutSecrets(): void
    {
        $this->setting('smtp_password', '');
        $admin = $this->admin();
        $admin->submit('admin/settings/actions/edit.php', [
            'public_upload' => 1, 'maintenance_mode' => 0, 'smtp_password' => 'Hush-hush', 'recaptcha_secret_key' => 'Hush-key', 'log_days' => 90
        ], 'admin/settings/view.php');
        $this->setting('smtp_password', '');
        $this->setting('recaptcha_secret_key', '');

        $entry = $this->entries()[0];
        self::assertStringContainsString('["public_upload","0","1"]', $entry);
        self::assertStringContainsString('["log_days","365","90"]', $entry);
        self::assertStringContainsString('["smtp_password"]', $entry);
        self::assertStringNotContainsString('maintenance_mode', $entry);
        self::assertStringNotContainsString('Hush', $entry);
        self::assertStringContainsString('Uploads without an account: Off &rarr; On', $admin->get(self::PAGE)->body);
    }

    public function testContentChangesAreRecorded(): void
    {
        $admin = $this->admin();
        $admin->submit('admin/pages/actions/add.php', ['slug' => 'log-test', 'title' => 'Test', 'content' => 'x', 'lang_id' => $this->app->value("SELECT id FROM languages WHERE language_code = 'en'")], 'admin/pages/add.php');
        $admin->submit('admin/pages/actions/delete.php', ['slug' => ['log-test']], 'admin/pages/view.php');
        $admin->submit('admin/custom/actions/save.php', ['button' => 'css', 'editor' => 'a {}'], 'admin/custom/view.php');
        $admin->submit('admin/languages/actions/changeStatus.php', ['lang' => 'it', 'status' => 'inactive'], 'admin/custom/view.php');

        self::assertSame(['page_created log-test', 'page_deleted log-test', 'custom_code_updated custom.css', 'language_disabled it'], $this->entries());
    }

    public function testLogCanBeFiltered(): void
    {
        $bob = $this->createUser('bob');
        $this->createUser('bobby');
        $rows = [['login_success', $bob, 'bob', ''], ['login_success', null, 'bobby', ''], ['user_updated', 1, 'admin', 'bob'], ['file_blocked', 1, 'admin', '100%_<b>.txt']];

        foreach ($rows as $row) {
            $this->app->query("INSERT INTO activity_log (action, user_id, username, subject, ip_address) VALUES (?, ?, ?, ?, '192.0.2.5')", $row);
        }

        $admin = $this->admin();
        $count = fn(string $query) => substr_count($admin->get(self::PAGE . "?{$query}")->body, '<div class="text-break">');
        self::assertSame(5, $count(''));
        self::assertSame(3, $count('group=logins'));
        self::assertSame(5, $count('group=unknown'));
        self::assertSame(3, $count('search=bob'));
        self::assertSame(1, $count('search=' . urlencode('%_')));
        self::assertSame(4, $count('search=192.0.2'));
        self::assertSame(2, $count("user={$bob}"), 'What bob did and what was done with his account');
        self::assertStringContainsString('100%_&lt;b&gt;.txt', $admin->get(self::PAGE)->body);
    }

    public function testOldEntriesAreDeleted(): void
    {
        // Every entry can delete old ones, also the one of the login below
        $this->setting('log_days', '0');

        foreach ([400, 100, 10] as $days) {
            $this->app->query("INSERT INTO activity_log (action, username, subject, ip_address, created_at) VALUES ('login_success', ?, '', '', ?)", ["d{$days}", date('Y-m-d H:i:s', time() - $days * 86400)]);
        }

        $admin = $this->admin();
        $left = function (string $setting) use ($admin) {
            $this->setting('log_days', $setting);
            $admin->get(self::PAGE);

            return array_column($this->app->query("SELECT username FROM activity_log WHERE username LIKE 'd%' ORDER BY id"), 'username');
        };

        self::assertSame(['d400', 'd100', 'd10'], $left('0'));
        self::assertSame(['d100', 'd10'], $left('1'), 'Unknown values must not empty the log');
        self::assertSame(['d10'], $left('30'));
    }

    public function testEverythingWorksWithoutTheTable(): void
    {
        $this->app->query('RENAME TABLE activity_log TO activity_log_away');

        try {
            $this->admin();
        } finally {
            $this->app->query('RENAME TABLE activity_log_away TO activity_log');
        }
    }

    public function testOnlyAdminsSeeTheLog(): void
    {
        self::assertSame('index.php', $this->loggedInUser('bob')->get(self::PAGE)->location);
        self::assertSame('login.php', $this->guest()->get(self::PAGE)->location);
    }

    public function testEveryActionHasATextAndAGroup(): void
    {
        // The tests do not load the classes of Uploady
        require_once $this->app->path('src/Uploady/ActivityLog.php');
        $actions = array_merge(...array_values(ActivityLog::ACTIONS));
        $texts = json_decode(file_get_contents($this->app->path('languages/en.json')), true)['admin'];

        foreach ($actions as $action) {
            self::assertArrayHasKey("log_{$action}", $texts);
        }

        $used = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->app->path(''), \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if ($file->getExtension() === 'php' && !preg_match('#[\\\\/](vendor|assets|uploads)[\\\\/]#', $file->getPathname())) {
                preg_match_all("/(?:\\\$log|ActivityLog\(\\\$db\)\))->(?:add|addForFile|addFailedLogin)\('(\w+)'/", file_get_contents($file->getPathname()), $matches);
                $used = [...$used, ...$matches[1]];
            }
        }

        sort($actions);
        $used = array_values(array_unique($used));
        sort($used);
        self::assertSame($actions, $used);
    }
}
