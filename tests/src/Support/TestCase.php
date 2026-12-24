<?php

namespace Uploady\Tests\Support;

use PHPUnit\Framework\TestCase as PhpUnitTestCase;

abstract class TestCase extends PhpUnitTestCase
{
    protected App $app;

    protected function setUp(): void
    {
        $this->app = App::get();
        $this->app->reset();
    }

    protected function assertPostConditions(): void
    {
        self::assertSame([], $this->app->phpErrors(), 'PHP reported errors during the test');
    }

    /**
     * A new visitor who is not logged in
     */
    protected function guest(): Browser
    {
        return new Browser($this->app->url);
    }

    /**
     * Create an account and return its id
     */
    protected function createUser(string $username, array $columns = []): int
    {
        $columns += [
            'username' => $username,
            'email' => "{$username}@example.com",
            'password' => password_hash(App::PASSWORD, PASSWORD_BCRYPT, ['cost' => 4]),
            'user_id' => hash('sha256', $username),
            'role' => 1,
            'api_key' => "key-{$username}",
            'is_active' => 1,
        ];

        $this->app->query(sprintf(
            'INSERT INTO users (%s) VALUES (%s)',
            implode(', ', array_keys($columns)),
            implode(', ', array_fill(0, count($columns), '?'))
        ), array_values($columns));

        return (int) $this->app->db->lastInsertId();
    }

    /**
     * Create an account and log in to it
     */
    protected function loggedInUser(string $username, array $columns = []): Browser
    {
        $this->createUser($username, $columns);

        return $this->loggedIn($username);
    }

    protected function admin(): Browser
    {
        return $this->loggedIn(App::ADMIN);
    }

    protected function loggedIn(string $username, string $password = App::PASSWORD): Browser
    {
        $browser = $this->guest();
        self::assertSame('index.php', $browser->login($username, $password)->location, "{$username} can't log in");

        return $browser;
    }

    protected function setting(string $key, string $value): void
    {
        $this->app->query('UPDATE settings SET setting_value = ? WHERE setting_key = ?', [$value, $key]);
    }

    /**
     * Get a column of an account
     */
    protected function user(string $username, string $column): mixed
    {
        return $this->app->value("SELECT {$column} FROM users WHERE username = ?", [$username]);
    }

    protected function countFiles(?string $username = null): int
    {
        return (int) ($username === null
            ? $this->app->value('SELECT COUNT(*) FROM files')
            : $this->app->value('SELECT COUNT(*) FROM files WHERE user_id = ?', [hash('sha256', $username)]));
    }

    /**
     * The uploaded files of an account that are on the disk
     */
    protected function filesOnDisk(string $username): array
    {
        return array_map('basename', glob($this->app->path('uploads/' . hash('sha256', $username) . '/*')));
    }

    protected function assertCanUseAdminPanel(Browser $browser): void
    {
        self::assertSame(200, $browser->get('admin/index.php')->status);
    }

    protected function assertCannotUseAdminPanel(Browser $browser): void
    {
        self::assertSame(302, $browser->get('admin/index.php')->status);
        self::assertSame(302, $browser->get('admin/settings/view.php')->status);
    }
}
