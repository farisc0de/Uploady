<?php

namespace Uploady\Tests;

use RobThree\Auth\Providers\Qr\BaconQrCodeProvider;
use RobThree\Auth\TwoFactorAuth;
use Uploady\Tests\Support\App;
use Uploady\Tests\Support\Browser;
use Uploady\Tests\Support\TestCase;

final class BackupCodesTest extends TestCase
{
    private const SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';
    private const PAGE = 'profile/auth.php';
    private const LOGIN = 'auth.php?backup=1';

    protected function setUp(): void
    {
        parent::setUp();

        // The tests do not load the classes of Uploady
        require_once $this->app->path('vendor/autoload.php');
        $this->guest()->get('login.php');
        $this->app->query('DELETE FROM backup_codes');
        $this->app->query('DELETE FROM activity_log');
    }

    private function phoneCode(): string
    {
        return (new TwoFactorAuth(new BaconQrCodeProvider(format: 'svg')))->getCode(self::SECRET);
    }

    /**
     * Turn on 2FA and return the codes from the page
     */
    private function enable(Browser $browser): array
    {
        $page = $browser->submit('profile/actions/auth.php', [
            'enable' => 1, 'current_password' => App::PASSWORD, 'otp_secret' => self::SECRET, 'otp_code' => $this->phoneCode(),
        ], self::PAGE)->location;

        return $this->codes($browser->get($page)->body);
    }

    private function codes(string $body): array
    {
        preg_match_all('#<li>([A-Z2-9]{4}-[A-Z2-9]{4}-[A-Z2-9]{4})</li>#', $body, $codes);

        return $codes[1];
    }

    private function enterPassword(string $username): Browser
    {
        $browser = $this->guest();
        self::assertSame('auth.php', $browser->login($username)->location);

        return $browser;
    }

    private function countCodes(): int
    {
        return (int) $this->app->value('SELECT COUNT(*) FROM backup_codes');
    }

    public function testCodesAreShownOnceAndStoredAsHashes(): void
    {
        $bob = $this->loggedInUser('bob');
        $codes = $this->enable($bob);

        self::assertCount(10, array_unique($codes));
        self::assertSame([], $this->codes($bob->get(self::PAGE)->body), 'Only once');
        self::assertStringContainsString('10 left', $bob->get(self::PAGE)->body);
        self::assertSame(10, $this->countCodes());

        $stored = json_encode($this->app->query('SELECT * FROM backup_codes')) . json_encode($this->app->query('SELECT * FROM activity_log'));

        foreach ($codes as $code) {
            self::assertStringNotContainsString($code, $stored);
            self::assertStringNotContainsString(str_replace('-', '', $code), $stored);
        }
    }

    public function testCodeWorksOnce(): void
    {
        [$first, $second] = $this->enable($this->loggedInUser('bob'));

        $bob = $this->enterPassword('bob');
        self::assertSame('auth.php', $bob->get('index.php')->location, 'The login is not complete');
        self::assertStringContainsString('auth.php?backup=1', $bob->get('auth.php')->body);
        self::assertStringContainsString('msg=backup_code_used', $bob->post(self::LOGIN, ['backup_code' => $first])->location);
        self::assertSame(200, $bob->get('index.php')->status);
        self::assertStringContainsString('9 left', $bob->get(self::PAGE)->body);

        $again = $this->enterPassword('bob');
        self::assertStringContainsString('alert-danger', $again->post(self::LOGIN, ['backup_code' => $first])->body);
        self::assertSame('auth.php', $again->get('index.php')->location);
        self::assertStringContainsString('msg=backup_code_used', $again->post(self::LOGIN, ['backup_code' => ' ' . strtolower(str_replace('-', ' ', $second)) . ' '])->location, 'It can be typed in other ways');

        self::assertSame(
            ['account_2fa_enabled', 'login_backup_code', 'login_code_failed', 'login_backup_code'],
            array_column($this->app->query("SELECT action FROM activity_log WHERE action <> 'login_success' ORDER BY id"), 'action')
        );
    }

    public function testCodesOfOthersDoNotWork(): void
    {
        $codes = $this->enable($this->loggedInUser('bob'));
        $this->createUser('eve', ['otp_status' => 1, 'otp_secret' => self::SECRET]);
        $eve = $this->enterPassword('eve');

        foreach ([$codes[0], '', '000000', str_repeat('A', 12), "' OR 1=1 -- x"] as $i => $code) {
            $eve->post(self::LOGIN, ['backup_code' => $code]);
            self::assertSame('auth.php', $eve->get('index.php')->location, "{$i}");
            $this->app->query('UPDATE users SET failed_login = 0');
        }

        $eve->post(self::LOGIN, ['backup_code' => [$codes[0]]]);
        self::assertSame('auth.php', $eve->get('index.php')->location);
        self::assertSame(10, $this->countCodes());
    }

    public function testCodesCannotBeGuessed(): void
    {
        $codes = $this->enable($this->loggedInUser('bob'));
        $thief = $this->enterPassword('bob');

        for ($i = 0; $i < 12; $i++) {
            $thief->post($i % 2 ? self::LOGIN : 'auth.php', ['backup_code' => 'AAAA-BBBB-CCCC', 'otp_code' => '000000']);
        }

        self::assertStringContainsString('alert-danger', $thief->post(self::LOGIN, ['backup_code' => $codes[0]])->body);
        self::assertSame('auth.php', $thief->get('index.php')->location);
        self::assertSame(10, $this->countCodes(), 'A code is not lost while the account is locked');
    }

    public function testNewCodesReplaceTheOldOnes(): void
    {
        $bob = $this->loggedInUser('bob');
        $old = $this->enable($bob);
        $create = fn(string $password) => $bob->submit('profile/actions/auth.php', ['codes' => 1, 'codes_password' => $password], self::PAGE)->location;

        self::assertStringContainsString('msg=wrong_password', $create('wrong'));
        self::assertSame(10, $this->countCodes());

        $page = $create(App::PASSWORD);
        self::assertStringContainsString('msg=backup_codes_created', $page);
        $new = $this->codes($bob->get($page)->body);
        self::assertCount(10, $new);
        self::assertSame([], array_intersect($old, $new));
        self::assertSame(1, (int) $this->user('bob', 'otp_status'));

        $other = $this->enterPassword('bob');
        $other->post(self::LOGIN, ['backup_code' => $old[0]]);
        self::assertSame('auth.php', $other->get('index.php')->location);
        self::assertStringContainsString('msg=backup_code_used', $other->post(self::LOGIN, ['backup_code' => $new[0]])->location);
    }

    public function testCodesAreDeletedWith2faAndTheAccount(): void
    {
        $bob = $this->loggedInUser('bob');
        $this->enable($bob);
        $bob->submit('profile/actions/auth.php', ['disable' => 1, 'current_password' => App::PASSWORD], self::PAGE);
        self::assertSame(0, $this->countCodes());

        $bob->submit('profile/actions/auth.php', ['codes' => 1, 'codes_password' => App::PASSWORD], 'index.php');
        self::assertSame(0, $this->countCodes(), 'Codes need 2FA');

        $this->enable($bob);
        $bob->submit('profile/actions/delete_me.php', ['delete_password' => App::PASSWORD], 'index.php');
        self::assertSame(0, $this->countCodes());

        $this->enable($this->loggedInUser('eve'));
        $this->admin()->submit('admin/users/actions/delete.php', ['userid' => [$this->user('eve', 'id')]], 'admin/users/view.php');
        self::assertSame(0, $this->countCodes());
    }

    /**
     * Users who turned on 2FA before this version have no codes
     */
    public function testOldUsersAreToldToCreateCodes(): void
    {
        $this->createUser('bob', ['otp_status' => 1, 'otp_secret' => self::SECRET]);
        $bob = $this->enterPassword('bob');
        $bob->post('auth.php', ['otp_code' => $this->phoneCode()]);

        self::assertStringContainsString('0 left', $bob->get('profile/account.php')->body);
        self::assertStringContainsString('0 left', $bob->get(self::PAGE)->body);
    }

    public function testEverythingWorksWithoutTheTable(): void
    {
        $this->app->query('DROP TABLE backup_codes');

        try {
            $bob = $this->loggedInUser('bob');
            self::assertSame([], $this->enable($bob));
            self::assertSame(1, (int) $this->user('bob', 'otp_status'));
            self::assertSame(200, $bob->get('profile/account.php')->status);
            $other = $this->enterPassword('bob');
            self::assertStringContainsString('alert-danger', $other->post(self::LOGIN, ['backup_code' => 'AAAA-BBBB-CCCC'])->body);
            self::assertSame('index.php', $other->post('auth.php', ['otp_code' => $this->phoneCode()])->location);
        } finally {
            $this->app->query("UPDATE settings SET setting_value = '14' WHERE setting_key = 'db_version'");
            $this->guest()->get('login.php');
            $this->app->ignoreErrors();
        }
    }
}
