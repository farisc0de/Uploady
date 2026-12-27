<?php

namespace Uploady\Tests;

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
            'id' => $this->user($username, 'id'), 'username' => $username, 'email' => "{$username}@example.com", 'password' => $password,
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
            'id' => $id, 'username' => $name, 'email' => "{$name}@example.com", 'password' => $password,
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
        $bob->submit('profile/actions/auth.php', ['enable' => 1, 'otp_secret' => self::SECRET, 'otp_code' => $code], 'profile/auth.php');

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
        $this->app->query("UPDATE settings SET setting_value = '14' WHERE setting_key = 'db_version'");
        $bob = $this->loggedInUser('bob');
        $this->assertLoggedIn($bob);
        self::assertStringContainsString('msg=error', $bob->submit('profile/actions/sessions.php', [], 'profile/account.php')->location);

        $this->app->query("UPDATE settings SET setting_value = '13' WHERE setting_key = 'db_version'");
        $this->assertLoggedIn($bob);
        self::assertSame(0, (int) $this->user('bob', 'session_version'));
        $this->app->ignoreErrors();
    }
}
