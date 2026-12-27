<?php

namespace Uploady\Tests;

use Uploady\Tests\Support\App;
use PHPUnit\Framework\Attributes\DataProvider;
use Uploady\Tests\Support\Browser;
use Uploady\Tests\Support\TestCase;

final class TwoFactorTest extends TestCase
{
    private const SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    /**
     * A user who entered the password but not the code
     */
    private function halfLoggedIn(string $username, array $columns = []): Browser
    {
        $this->createUser($username, $columns + ['otp_status' => 1, 'otp_secret' => self::SECRET]);

        return $this->enterPassword($username);
    }

    private function enterPassword(string $username): Browser
    {
        $browser = $this->guest();
        self::assertSame('auth.php', $browser->login($username)->location);

        return $browser;
    }

    /**
     * The current code of the authenticator app (RFC 6238)
     */
    private function code(string $secret = self::SECRET): string
    {
        $bits = '';

        foreach (str_split($secret) as $char) {
            $bits .= sprintf('%05b', strpos('ABCDEFGHIJKLMNOPQRSTUVWXYZ234567', $char));
        }

        $key = implode('', array_map(fn($byte) => chr(bindec($byte)), str_split($bits, 8)));
        $hash = hash_hmac('sha1', pack('J', intdiv(time(), 30)), $key, true);
        $number = unpack('N', $hash, ord($hash[19]) & 15)[1] & 0x7FFFFFFF;

        return sprintf('%06d', $number % 1_000_000);
    }

    public function testLoginIsRecordedAfterTheCode(): void
    {
        $actions = fn() => array_column($this->app->query('SELECT action FROM activity_log ORDER BY id'), 'action');
        $this->guest()->get('login.php');
        $this->app->query('DELETE FROM activity_log');

        $bob = $this->halfLoggedIn('bob');
        self::assertSame([], $actions(), 'The login is not complete');

        $bob->post('auth.php', ['otp_code' => '000']);
        $bob->post('auth.php', ['otp_code' => $this->code()]);
        self::assertSame(['login_code_failed', 'login_success'], $actions());
    }

    #[DataProvider('protectedPages')]
    public function testPagesNeedTheCode(string $page): void
    {
        $admin = $this->halfLoggedIn('boss', ['role' => 3]);

        self::assertSame('auth.php', $admin->get($page)->location);
    }

    public static function protectedPages(): array
    {
        return array_map(fn($page) => [$page], [
            'index.php',
            'index.php?auth.php',
            'index.php/auth.php',
            'profile/account.php',
            'profile/auth.php',
            'admin/index.php',
            'admin/index.php?auth.php',
        ]);
    }

    public function testLoginWithTheCode(): void
    {
        $bob = $this->halfLoggedIn('bob');

        self::assertSame('', $bob->post('auth.php', ['otp_code' => '000000'])->location);
        self::assertSame('index.php', $bob->post('auth.php', ['otp_code' => $this->code()])->location);
        self::assertSame(200, $bob->get('index.php')->status);
        self::assertSame(0, $this->user('bob', 'failed_login'));
    }

    public function testCodesCannotBeGuessedWithoutLimit(): void
    {
        $bob = $this->halfLoggedIn('bob');

        for ($i = 0; $i < 3; $i++) {
            $bob->post('auth.php', ['otp_code' => '000000']);
        }

        // A new login must not reset the counter
        $bob = $this->enterPassword('bob');

        for ($i = 0; $i < 3; $i++) {
            $bob->post('auth.php', ['otp_code' => '000000']);
        }

        self::assertSame(5, $this->user('bob', 'failed_login'));
        self::assertSame('', $bob->post('auth.php', ['otp_code' => $this->code()])->location);
        self::assertSame('', $this->guest()->login('bob')->location);
    }

    public function testDeviceCannotBeTrustedWithAForgedCookie(): void
    {
        $this->halfLoggedIn('bob');
        $hash = hash('sha256', '');
        $forged = [
            ['2fa' => $hash, 'device_id' => '1'],
            ['trusted_device' => (time() + 1000) . ".{$hash}"],
        ];

        foreach ($forged as $cookies) {
            $bob = $this->guest();
            array_map($bob->setCookie(...), array_keys($cookies), $cookies);

            self::assertSame('auth.php', $bob->login('bob')->location);
            self::assertSame('', $bob->get('auth.php')->location);
            self::assertSame('auth.php', $bob->get('index.php')->location);
        }
    }

    public function testDeviceCanBeTrusted(): void
    {
        $bob = $this->halfLoggedIn('bob');
        $bob->post('auth.php', ['otp_code' => $this->code(), 'remberme' => 'on']);
        $token = $bob->cookie('trusted_device');
        self::assertNotNull($token);

        $sameDevice = function (string $username) use ($token): string {
            $browser = $this->guest();
            $browser->setCookie('trusted_device', $token);
            self::assertSame('auth.php', $browser->login($username)->location);

            return $browser->get('auth.php')->location;
        };

        self::assertSame('index.php', $sameDevice('bob'));

        $this->createUser('eve', ['otp_status' => 1, 'otp_secret' => self::SECRET]);
        self::assertSame('', $sameDevice('eve'), 'The device is only trusted for one account');

        $this->app->query("UPDATE users SET otp_secret = ? WHERE username = 'bob'", [strrev(self::SECRET)]);
        self::assertSame('', $sameDevice('bob'), 'A new secret revokes the device');
    }

    /**
     * PHP can read the start of the hash as an exponent, for example 1800000000.5e3
     */
    public function testDeviceIsTrustedWithEveryHash(): void
    {
        $this->createUser('bob', ['otp_status' => 1, 'otp_secret' => self::SECRET]);
        $key = self::SECRET . $this->user('bob', 'password');
        $expires = time() + 1000;

        do {
            $expires++;
            $hash = hash_hmac('sha256', hash('sha256', 'bob') . "|{$expires}", $key);
        } while (!preg_match('/^\d*e\d/', $hash));

        $bob = $this->guest();
        $bob->setCookie('trusted_device', "{$expires}.{$hash}");
        $bob->login('bob');

        self::assertSame('index.php', $bob->get('auth.php')->location);
    }

    public function testUserCanEnableAndDisableTwoFactor(): void
    {
        $bob = $this->loggedInUser('bob');
        self::assertStringContainsString('src="data:image/svg+xml;base64,', $bob->get('profile/auth.php')->body);

        $bob->submit('profile/actions/auth.php', [
            'enable' => 1, 'current_password' => App::PASSWORD, 'otp_secret' => self::SECRET, 'otp_code' => $this->code(),
        ], 'profile/auth.php');
        self::assertSame(1, $this->user('bob', 'otp_status'));

        $bob->submit('profile/actions/auth.php', ['disable' => 1, 'current_password' => App::PASSWORD], 'profile/auth.php');
        self::assertSame(0, $this->user('bob', 'otp_status'));
    }

    public function testWrongCodeShowsAnErrorWhenTwoFactorIsEnabled(): void
    {
        $bob = $this->loggedInUser('bob');

        $page = $bob->submit('profile/actions/auth.php', [
            'enable' => 1, 'current_password' => App::PASSWORD, 'otp_secret' => self::SECRET, 'otp_code' => '000000',
        ], 'profile/auth.php')->location;

        self::assertStringContainsString('alert-danger', $bob->get($page)->body);
        self::assertSame(0, $this->user('bob', 'otp_status'));
    }

    public function testUserCannotChangeTheTwoFactorOfSomeoneElse(): void
    {
        $id = $this->createUser('bob', ['otp_status' => 1, 'otp_secret' => self::SECRET]);
        $eve = $this->loggedInUser('eve');
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

        $eve->submit('profile/actions/auth.php', [
            'id' => $id, 'enable' => 1, 'current_password' => App::PASSWORD, 'otp_secret' => $secret, 'otp_code' => $this->code($secret),
        ], 'profile/auth.php');
        $eve->submit('profile/actions/auth.php', ['id' => $id, 'disable' => 1, 'current_password' => App::PASSWORD], 'profile/auth.php');

        self::assertSame(1, $this->user('bob', 'otp_status'));
        self::assertSame(self::SECRET, $this->user('bob', 'otp_secret'));
    }
}
