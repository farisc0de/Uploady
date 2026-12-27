<?php

namespace Uploady\Tests;

use Uploady\Tests\Support\App;
use RobThree\Auth\Providers\Qr\BaconQrCodeProvider;
use RobThree\Auth\TwoFactorAuth;
use Uploady\Tests\Support\Browser;
use Uploady\Tests\Support\TestCase;

/**
 * A stolen session must not stay logged in after the password was changed
 */
final class SessionTest extends TestCase
{
    private const SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    protected function setUp(): void
    {
        parent::setUp();

        // The tests do not load the classes of Uploady
        require_once $this->app->path('vendor/autoload.php');
        $this->guest()->get('login.php');
    }

    private function assertLoggedIn(Browser $browser, string $message = ''): void
    {
        self::assertSame(200, $browser->get('profile/my_files.php')->status, $message);
    }

    private function assertLoggedOut(Browser $browser, string $message = ''): void
    {
        self::assertSame('logout.php', $browser->get('profile/my_files.php')->location, $message);
        $browser->get('logout.php');
        self::assertSame('login.php', $browser->get('profile/my_files.php')->location, $message);
    }

    private function saveProfile(Browser $browser, string $username, string $password = ''): string
    {
        return $browser->submit('profile/actions/update.php', [
            'id' => $this->user($username, 'id'), 'username' => $username, 'email' => "{$username}@example.com", 'password' => $password, 'current_password' => App::PASSWORD,
        ], 'profile/account.php')->location;
    }

    public function testNewPasswordEndsOtherSessions(): void
    {
        $owner = $this->loggedInUser('bob');
        $thief = $this->loggedIn('bob');
        $eve = $this->loggedInUser('eve');

        self::assertStringContainsString('msg=profile_updated', $this->saveProfile($owner, 'bob'));
        $this->assertLoggedIn($thief, 'Other changes do not end a session');

        self::assertStringContainsString('msg=profile_updated', $this->saveProfile($owner, 'bob', 'New-Passw0rd'));
        $this->assertLoggedIn($owner);
        $this->assertLoggedOut($thief);
        $this->assertLoggedIn($eve);
        $this->loggedIn('bob', 'New-Passw0rd');
    }

    public function testNewPasswordFromAnAdminEndsAllSessions(): void
    {
        $bob = $this->loggedInUser('bob');
        $admin = $this->admin();
        $save = fn(int $id, string $name, string $password, array $more = []) => $admin->submit('admin/users/actions/update.php', $more + [
            'id' => $id, 'username' => $name, 'email' => "{$name}@example.com", 'password' => $password, 'current_password' => App::PASSWORD,
        ], "admin/users/edit.php?id={$id}");

        $save($this->user('bob', 'id'), 'bob', '', ['role' => 1, 'is_active' => 1]);
        $this->assertLoggedIn($bob);
        $save($this->user('bob', 'id'), 'bob', 'New-Passw0rd', ['role' => 1, 'is_active' => 1]);
        $this->assertLoggedOut($bob);

        // Admins stay logged in after they change their own password here
        $other = $this->admin();
        $password = $this->app->value('SELECT password FROM users WHERE id = 1');
        $save(1, 'admin', 'New-Passw0rd');

        try {
            self::assertSame(200, $admin->get('admin/index.php')->status);
            self::assertSame('logout.php', $other->get('admin/index.php')->location);
        } finally {
            $this->app->query('UPDATE users SET password = ? WHERE id = 1', [$password]);
        }
    }

    public function testResetPasswordEndsAllSessions(): void
    {
        $bob = $this->loggedInUser('bob', ['reset_hash' => hash('sha256', 'token'), 'created_at' => gmdate('Y-m-d H:i:s')]);
        $this->guest()->post('reset.php?token=token', ['password' => 'N3w-password', 'confirmPassword' => 'N3w-password']);
        $this->loggedIn('bob', 'N3w-password');

        $this->assertLoggedOut($bob);
    }

    public function testOtherDevicesCanBeLoggedOut(): void
    {
        $bob = $this->loggedInUser('bob');
        $phone = $this->loggedIn('bob');
        $eve = $this->loggedInUser('eve');

        self::assertStringContainsString('msg=csrf', $phone->post('profile/actions/sessions.php', ['csrf' => 'x'])->location);
        $phone->get('profile/actions/sessions.php');
        $this->assertLoggedIn($bob);

        self::assertStringContainsString('msg=sessions_ended', $bob->submit('profile/actions/sessions.php', [], 'profile/account.php')->location);
        $this->assertLoggedIn($bob);
        $this->assertLoggedOut($phone);
        $this->assertLoggedIn($eve);
        $this->loggedIn('bob');
        self::assertSame(1, (int) $this->app->value("SELECT COUNT(*) FROM activity_log WHERE action = 'account_sessions_ended'"));
        $this->app->query("DELETE FROM activity_log WHERE action = 'account_sessions_ended'");
    }

    public function testOldSessionCannotUploadOrDelete(): void
    {
        $this->setting('public_upload', '1');
        $bob = $this->loggedInUser('bob');
        $thief = $this->loggedIn('bob');
        $id = $bob->upload()->json('file_id');
        $token = $thief->token('index.php');
        $bob->submit('profile/actions/sessions.php', [], 'profile/account.php');

        self::assertSame(302, $thief->upload('new.txt', 'new')->status);
        self::assertSame(302, $thief->post('actions/delete_file.php', ['csrf' => $token, 'file_id' => $id])->status);
        self::assertSame(1, $this->countFiles());
    }

    public function testTurningOn2faEndsOtherSessions(): void
    {
        $bob = $this->loggedInUser('bob');
        $thief = $this->loggedIn('bob');
        $code = (new TwoFactorAuth(new BaconQrCodeProvider(format: 'svg')))->getCode(self::SECRET);
        $bob->submit('profile/actions/auth.php', ['enable' => 1, 'current_password' => App::PASSWORD, 'otp_secret' => self::SECRET, 'otp_code' => $code], 'profile/auth.php');

        self::assertSame(1, (int) $this->user('bob', 'otp_status'));
        $this->assertLoggedIn($bob);
        $this->assertLoggedOut($thief);
    }

    public function testTrustedDevicesAreForgotten(): void
    {
        $this->createUser('bob', ['otp_status' => 1, 'otp_secret' => self::SECRET]);
        $code = fn() => (new TwoFactorAuth(new BaconQrCodeProvider(format: 'svg')))->getCode(self::SECRET);
        $browser = $this->guest();
        $browser->login('bob');
        $browser->post('auth.php', ['otp_code' => $code(), 'remberme' => 1]);
        $this->assertLoggedIn($browser);

        $browser->get('logout.php');
        $browser->login('bob');
        self::assertSame('index.php', $browser->get('auth.php')->location, 'The device is trusted');

        $browser->submit('profile/actions/sessions.php', [], 'profile/account.php');
        $this->assertLoggedIn($browser);
        $browser->get('logout.php');
        $browser->login('bob');
        self::assertSame(200, $browser->get('auth.php')->status, 'It needs a code again');
    }

    /**
     * Nobody should be logged out by the update
     */
    public function testSessionsSurviveTheUpdate(): void
    {
        $this->app->query('ALTER TABLE users DROP COLUMN session_version');
        $this->app->query("UPDATE settings SET setting_value = '20' WHERE setting_key = 'db_version'");
        $bob = $this->loggedInUser('bob');
        $this->assertLoggedIn($bob);
        self::assertStringContainsString('msg=error', $bob->submit('profile/actions/sessions.php', [], 'profile/account.php')->location);

        $this->app->query("UPDATE settings SET setting_value = '13' WHERE setting_key = 'db_version'");
        $this->assertLoggedIn($bob);
        self::assertSame(0, (int) $this->user('bob', 'session_version'));
        $this->app->ignoreErrors();
    }

    /**
     * A stolen cookie is not another session, but the same one
     */
    public function testStolenCookieStopsWorking(): void
    {
        foreach (['password', 'button'] as $way) {
            $owner = $this->loggedInUser("bob{$way}");
            $thief = $this->guest();
            $thief->setCookie('PHPSESSID', $owner->cookie('PHPSESSID'));
            $this->assertLoggedIn($thief);

            $way === 'password'
                ? $this->saveProfile($owner, "bob{$way}", 'New-Passw0rd')
                : $owner->submit('profile/actions/sessions.php', [], 'profile/account.php');

            $this->assertLoggedIn($owner);
            self::assertSame('login.php', $thief->get('profile/my_files.php')->location, $way);
            $this->assertLoggedIn($owner);
        }

        $this->app->query("DELETE FROM activity_log WHERE action = 'account_sessions_ended'");
    }

    public function testImportantChangesNeedTheCurrentPassword(): void
    {
        $bob = $this->loggedInUser('bob');
        $before = $this->app->query("SELECT * FROM users WHERE username = 'bob'");
        $profile = ['id' => $this->user('bob', 'id'), 'username' => 'bob', 'email' => 'bob@example.com', 'password' => ''];
        $code = (new TwoFactorAuth(new BaconQrCodeProvider(format: 'svg')))->getCode(self::SECRET);
        $changes = [
            ['profile/actions/update.php', ['password' => 'New-Passw0rd'] + $profile, 'current_password'],
            ['profile/actions/update.php', ['email' => 'thief@example.com'] + $profile, 'current_password'],
            ['profile/actions/auth.php', ['enable' => 1, 'otp_secret' => self::SECRET, 'otp_code' => $code], 'current_password'],
            ['profile/actions/api_key.php', ['replace' => 1], 'api_password'],
            ['profile/actions/api_key.php', [], 'api_password'],
            ['profile/actions/delete_me.php', [], 'delete_password'],
        ];

        foreach ($changes as $i => [$action, $fields, $name]) {
            self::assertStringContainsString('msg=wrong_password', $bob->submit($action, $fields, 'index.php')->location, "{$i} without a password");
        }

        $this->app->query('DELETE FROM rate_limits');

        foreach ($changes as $i => [$action, $fields, $name]) {
            self::assertStringContainsString('msg=wrong_password', $bob->submit($action, $fields + [$name => 'wrong'], 'index.php')->location, "{$i} with a wrong password");
        }

        self::assertSame($before, $this->app->query("SELECT * FROM users WHERE username = 'bob'"));
        self::assertStringContainsString('msg=wrong_password', $bob->submit($changes[0][0], $changes[0][1] + ['current_password[]' => 'x'], 'index.php')->location);

        // The name alone is not important
        self::assertStringContainsString('msg=profile_updated', $bob->submit('profile/actions/update.php', ['username' => 'robert'] + $profile, 'index.php')->location);
        self::assertGreaterThan(5, (int) $this->app->value("SELECT COUNT(*) FROM activity_log WHERE action = 'account_password_wrong'"));
        $this->app->query("DELETE FROM activity_log WHERE action = 'account_password_wrong'");
    }

    public function testPasswordWithSpecialCharactersIsAccepted(): void
    {
        $password = 'P&ss<w0rd"\'';
        $bob = $this->loggedInUser('bob');
        self::assertStringContainsString('msg=profile_updated', $this->saveProfile($bob, 'bob', $password));

        self::assertStringContainsString('#api', $bob->submit('profile/actions/api_key.php', ['api_password' => $password], 'profile/account.php')->location);
    }

    public function testCurrentPasswordCannotBeGuessed(): void
    {
        $bob = $this->loggedInUser('bob');
        $try = fn(string $password) => $bob->submit('profile/actions/api_key.php', ['api_password' => $password], 'index.php')->location;

        for ($i = 0; $i < 10; $i++) {
            self::assertStringContainsString('msg=wrong_password', $try("wrong{$i}"));
        }

        self::assertStringContainsString('msg=too_many_passwords', $try(App::PASSWORD));
        self::assertSame('index.php', $this->guest()->login('bob')->location, 'The owner can still log in');
        $this->app->query("DELETE FROM activity_log WHERE action = 'account_password_wrong'");
    }

    public function testApiKeyIsOnlyShownAfterThePassword(): void
    {
        $bob = $this->loggedInUser('bob');
        self::assertStringNotContainsString('key-bob', $bob->get('profile/account.php')->body);

        $bob->submit('profile/actions/api_key.php', ['api_password' => App::PASSWORD], 'profile/account.php');
        self::assertStringContainsString('key-bob', $bob->get('profile/account.php')->body);
        self::assertStringNotContainsString('key-bob', $bob->get('profile/account.php')->body, 'Only once');
        self::assertSame('key-bob', $this->user('bob', 'api_key'), 'It was only shown');
    }

    public function testSecretStaysAfterAWrongPassword(): void
    {
        $bob = $this->loggedInUser('bob');
        $page = $bob->submit('profile/actions/auth.php', ['enable' => 1, 'otp_secret' => self::SECRET, 'otp_code' => '1', 'current_password' => 'wrong'], 'profile/auth.php')->location;

        self::assertStringContainsString(self::SECRET, $bob->get($page)->body);
        self::assertStringNotContainsString(self::SECRET, $bob->get('profile/auth.php')->body);
        $this->app->query("DELETE FROM activity_log WHERE action = 'account_password_wrong'");
    }

    public function testAdminPanelDoesNotAvoidTheQuestion(): void
    {
        $admin = $this->admin();
        $this->createUser('bob');
        $save = fn(int $id, string $name, array $fields) => $admin->submit('admin/users/actions/update.php', $fields + [
            'id' => $id, 'username' => $name, 'email' => "{$name}@example.com", 'password' => '',
        ], "admin/users/edit.php?id={$id}")->location;

        self::assertStringContainsString('msg=wrong_password', $save(1, 'admin', ['password' => 'New-Passw0rd']));
        self::assertStringContainsString('msg=wrong_password', $save(1, 'admin', ['email' => 'thief@example.com', 'current_password' => 'x']));
        self::assertStringContainsString('msg=user_updated', $save(1, 'admin', []));
        self::assertSame('admin@example.com', $this->user('admin', 'email'));
        self::assertStringContainsString('msg=user_updated', $save($this->user('bob', 'id'), 'bob', ['password' => 'New-Passw0rd']), 'Admins can help other users');
        $this->app->query("DELETE FROM activity_log WHERE action = 'account_password_wrong'");
    }
}
