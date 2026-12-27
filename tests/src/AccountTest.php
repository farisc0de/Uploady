<?php

namespace Uploady\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use Uploady\Tests\Support\App;
use Uploady\Tests\Support\Browser;
use Uploady\Tests\Support\Response;
use Uploady\Tests\Support\TestCase;

final class AccountTest extends TestCase
{
    private function signUp(Browser $browser, string $username, ?string $email = null, string $password = App::PASSWORD): Response
    {
        return $browser->submit('signup.php', [
            'username' => $username,
            'email' => $email ?? "{$username}@example.com",
            'password' => $password,
        ]);
    }

    private function editProfile(Browser $browser, array $fields): Response
    {
        preg_match('/value="(\d+)" name="id"/', $browser->get('profile/account.php')->body, $id);

        return $browser->submit('profile/actions/update.php', $fields + ['id' => $id[1], 'password' => '', 'current_password' => App::PASSWORD], 'profile/account.php');
    }

    public function testNewAccountMustBeActivated(): void
    {
        $this->signUp($this->guest(), 'bob');
        self::assertSame(0, $this->user('bob', 'is_active'));
        self::assertSame(1, $this->user('bob', 'role'));

        $this->app->query("UPDATE users SET activation_hash = ? WHERE username = 'bob'", [hash('sha256', 'token')]);

        self::assertStringContainsString('alert-warning', $this->guest()->get('activate.php?token=wrong')->body);
        self::assertStringContainsString('alert-warning', $this->guest()->get('activate.php')->body);
        self::assertSame(0, $this->user('bob', 'is_active'));

        self::assertStringContainsString('alert-success', $this->guest()->get('activate.php?token=token&lang=ar')->body);
        $this->loggedIn('bob');
    }

    #[DataProvider('invalidAccounts')]
    public function testInvalidAccountIsNotCreated(string $username, string $email, string $password = App::PASSWORD): void
    {
        $this->createUser('bob');
        $accounts = $this->app->value('SELECT COUNT(*) FROM users');

        self::assertStringContainsString('alert-danger', $this->signUp($this->guest(), $username, $email, $password)->body);
        self::assertSame($accounts, $this->app->value('SELECT COUNT(*) FROM users'));
    }

    public static function invalidAccounts(): array
    {
        return [
            'username is taken' => ['bob', 'new@example.com'],
            'username is taken with other case' => ['BOB', 'new@example.com'],
            'email is taken' => ['new', 'bob@example.com'],
            'username is an email' => ['someone@example.com', 'new@example.com'],
            'username is too long' => [str_repeat('a', 26), 'new@example.com'],
            'username is empty' => ['', 'new@example.com'],
            'email is not valid' => ['new', 'admin'],
            'password is empty' => ['new', 'new@example.com', ''],
        ];
    }

    public function testSignupCanBeDisabled(): void
    {
        $this->setting('disable_signup', '1');

        self::assertSame('login.php', $this->guest()->get('signup.php')->location);
        self::assertSame('login.php', $this->guest()->post('signup.php', ['username' => 'bob'])->location);
    }

    public function testAccountsFromTheSameBrowserDoNotShareFiles(): void
    {
        $guest = $this->guest();
        $this->signUp($guest, 'bob');
        $this->signUp($guest, 'eve');

        self::assertNotNull($this->user('eve', 'user_id'));
        self::assertNotSame($this->user('bob', 'user_id'), $this->user('eve', 'user_id'));
    }

    public function testUserCanEditTheProfile(): void
    {
        $bob = $this->loggedInUser('bob');

        $response = $this->editProfile($bob, [
            'username' => 'robert', 'email' => 'robert@example.com', 'password' => 'Other&Pass1',
        ]);

        self::assertStringContainsString('msg=profile_updated', $response->location);
        self::assertSame(200, $bob->get('profile/my_files.php')->status);
        $this->loggedIn('robert', 'Other&Pass1');
    }

    #[DataProvider('namesOfTheAdmin')]
    public function testUserCannotBecomeTheAdminWithANewUsername(string $username): void
    {
        $eve = $this->loggedInUser('eve');

        $response = $this->editProfile($eve, ['username' => $username, 'email' => 'eve@example.com']);

        self::assertStringNotContainsString('profile_updated', $response->location);
        self::assertNotNull($this->user('eve', 'id'));
        $this->assertCannotUseAdminPanel($eve);
    }

    /**
     * The same, for accounts that changed the name before it was forbidden
     */
    #[DataProvider('namesOfTheAdmin')]
    public function testAccountIsNotFoundByItsUsername(string $username): void
    {
        $eve = $this->loggedInUser('eve');

        // New installations do not allow the same username twice
        $this->app->query('ALTER TABLE users DROP INDEX username');

        try {
            $this->app->query("UPDATE users SET username = ? WHERE username = 'eve'", [$username]);

            $this->assertCannotUseAdminPanel($eve);
            self::assertStringContainsString('eve@example.com', $eve->get('profile/account.php')->body);
        } finally {
            $this->app->query('DELETE FROM users WHERE id <> 1');
            $this->app->query('ALTER TABLE users ADD UNIQUE (username)');
        }
    }

    public static function namesOfTheAdmin(): array
    {
        return ['username' => ['admin'], 'email' => ['admin@example.com']];
    }

    public function testUserCannotEditAnotherAccount(): void
    {
        $id = $this->createUser('bob');
        $eve = $this->loggedInUser('eve');

        $response = $eve->submit('profile/actions/update.php', [
            'id' => $id, 'username' => 'hacked', 'email' => 'hacked@example.com', 'password' => 'x',
        ], 'profile/account.php');

        self::assertStringContainsString('msg=attack', $response->location);
        self::assertNotNull($this->user('bob', 'id'));
    }

    public function testDeletingTheAccountDeletesItsFiles(): void
    {
        $bob = $this->loggedInUser('bob');
        $eve = $this->loggedInUser('eve');
        $bob->upload();
        $eve->upload();

        $bob->post('profile/actions/delete_me.php', ['csrf' => 'wrong', 'delete_password' => App::PASSWORD]);
        $bob->get('profile/actions/delete_me.php?token=' . $bob->token('index.php'));
        $bob->submit('profile/actions/delete_me.php', ['delete_password' => 'wrong'], 'index.php');
        self::assertNotNull($this->user('bob', 'id'));

        $page = $bob->submit('profile/actions/delete_me.php', ['delete_password' => App::PASSWORD], 'index.php')->location;
        $page = $bob->get($page)->location;
        self::assertStringContainsString('alert-success', $bob->get($page)->body);

        self::assertNull($this->user('bob', 'id'));
        self::assertSame(0, $this->countFiles('bob'));
        self::assertSame([], $this->filesOnDisk('bob'));
        self::assertCount(1, $this->filesOnDisk('eve'));
    }
}
