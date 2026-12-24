<?php

namespace Uploady\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use Uploady\Tests\Support\App;
use Uploady\Tests\Support\TestCase;

final class LoginTest extends TestCase
{
    public function testUserCanLogInAndOut(): void
    {
        $bob = $this->loggedInUser('bob');
        self::assertSame(200, $bob->get('profile/my_files.php')->status);

        $bob->get('logout.php');
        self::assertSame('login.php', $bob->get('profile/my_files.php')->location);
    }

    public function testSessionCookieIsProtected(): void
    {
        foreach (['login.php', 'logout.php', 'admin/index.php', 'api/list/x'] as $page) {
            $cookies = preg_grep('/^Set-Cookie: PHPSESSID=/i', $this->guest()->headers($page));

            self::assertNotEmpty($cookies, $page);

            foreach ($cookies as $cookie) {
                self::assertMatchesRegularExpression('/; HttpOnly/i', $cookie, $page);
                self::assertMatchesRegularExpression('/; SameSite=Lax/i', $cookie, $page);
                self::assertDoesNotMatchRegularExpression('/; Secure/i', $cookie, 'Browsers ignore it without HTTPS');
            }
        }
    }

    public function testSessionCookieIsOnlySentWithHttpsIfTheWebsiteUsesIt(): void
    {
        $cookies = preg_grep('/^Set-Cookie: PHPSESSID=/i', $this->guest()->headers('login.php', ['X-Forwarded-Proto: https']));

        self::assertMatchesRegularExpression('/; Secure/i', (string) reset($cookies));
    }

    public function testWrongPasswordIsRejectedAndCounted(): void
    {
        $this->createUser('bob');

        $response = $this->guest()->login('bob', 'wrong');

        self::assertStringContainsString('alert-danger', $response->body);
        self::assertSame(1, $this->user('bob', 'failed_login'));
    }

    public function testLoginNeedsCsrfToken(): void
    {
        $this->createUser('bob');
        $guest = $this->guest();

        $response = $guest->post('login.php', ['username' => 'bob', 'password' => App::PASSWORD]);

        self::assertSame('', $response->location);
        self::assertSame('login.php', $guest->get('profile/my_files.php')->location);
    }

    public function testAccountIsLockedFor15MinutesAfterFiveWrongPasswords(): void
    {
        $this->createUser('bob', ['failed_login' => 5]);

        $this->app->query("UPDATE users SET last_login = now() - INTERVAL 14 MINUTE WHERE username = 'bob'");
        self::assertSame('', $this->guest()->login('bob')->location);

        $this->app->query("UPDATE users SET last_login = now() - INTERVAL 16 MINUTE WHERE username = 'bob'");
        self::assertSame('index.php', $this->guest()->login('bob')->location);
        self::assertSame(0, $this->user('bob', 'failed_login'));
    }

    public function testInactiveAccountCannotLogIn(): void
    {
        $this->createUser('bob', ['is_active' => 0]);

        self::assertSame('', $this->guest()->login('bob')->location);
    }

    public function testDeactivatedUserIsLoggedOut(): void
    {
        $bob = $this->loggedInUser('bob');

        $this->app->query("UPDATE users SET is_active = 0 WHERE username = 'bob'");

        self::assertSame('logout.php', $bob->get('profile/my_files.php')->location);
    }

    public function testDeletedUserIsLoggedOut(): void
    {
        $bob = $this->loggedInUser('bob');

        $this->app->query("DELETE FROM users WHERE username = 'bob'");

        self::assertSame('logout.php', $bob->get('profile/my_files.php')->location);
    }

    public function testPasswordCanBeResetOnce(): void
    {
        $password = 'New&<Pass>"1\'';
        $this->createUser('bob', ['reset_hash' => hash('sha256', 'token'), 'created_at' => gmdate('Y-m-d H:i:s')]);
        $fields = ['password' => $password, 'confirmPassword' => $password];

        self::assertStringNotContainsString('alert-danger', $this->guest()->post('reset.php?token=token', $fields)->body);
        $this->loggedIn('bob', $password);

        self::assertSame('expire.php', $this->guest()->post('reset.php?token=token', $fields)->location);
    }

    public function testWeakPasswordIsNotAcceptedInReset(): void
    {
        $this->createUser('bob', ['reset_hash' => hash('sha256', 'token'), 'created_at' => gmdate('Y-m-d H:i:s')]);

        $this->guest()->post('reset.php?token=token', ['password' => 'aaaaaaaa', 'confirmPassword' => 'aaaaaaaa']);

        $this->loggedIn('bob');
    }

    public function testResetLinkExpiresAfterADay(): void
    {
        $this->createUser('bob', [
            'reset_hash' => hash('sha256', 'token'),
            'created_at' => gmdate('Y-m-d H:i:s', time() - 25 * 3600),
        ]);

        self::assertSame('expire.php', $this->guest()->get('reset.php?token=token')->location);
        self::assertSame(200, $this->guest()->get('expire.php')->status);
    }

    public function testForgotPasswordDoesNotRevealWhichEmailsExist(): void
    {
        $this->createUser('bob');
        $pages = [];

        foreach (['bob@example.com', 'nobody@example.com'] as $email) {
            $body = $this->guest()->submit('forgot-password.php', ['email' => $email])->body;
            $pages[] = preg_replace('/[0-9a-f]{64}/', '', $body);
        }

        self::assertSame($pages[0], $pages[1]);
        self::assertNotNull($this->user('bob', 'reset_hash'));
    }

    #[DataProvider('invalidLanguages')]
    public function testUnknownLanguageFallsBackToEnglish(string $query): void
    {
        $guest = $this->guest();

        foreach (["login.php?{$query}", 'login.php'] as $page) {
            $response = $guest->get($page);

            self::assertStringContainsString('dir="ltr" lang="en"', $response->body);
            self::assertStringNotContainsString('<script>alert', $response->body);
        }
    }

    public static function invalidLanguages(): array
    {
        return [
            'script' => ['lang=' . urlencode('"><script>alert(1)</script>')],
            'unknown' => ['lang=zz'],
            'not active' => ['lang=fr'],
            'array' => ['lang[]=en'],
        ];
    }

    public function testArabicIsShownFromRightToLeft(): void
    {
        self::assertStringContainsString('dir="rtl" lang="ar"', $this->guest()->get('login.php?lang=ar')->body);
    }
}
