<?php

namespace Uploady\Tests;

use Uploady\Tests\Support\TestCase;

/**
 * Updates of the database, also if the database user is not allowed to change tables
 */
final class UpgradeTest extends TestCase
{
    private string $config = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->config = file_get_contents($this->app->path('config/config.php'));
        $this->guest()->get('login.php');
    }

    protected function tearDown(): void
    {
        $this->setDatabaseUser(null);
        $this->app->query("DROP USER IF EXISTS 'uploady_limited'@'%'");
        $this->app->query("DROP USER IF EXISTS 'uploady_limited'@'localhost'");
        // Everything is complete again for the next test
        $this->app->query("DELETE FROM settings WHERE setting_key = 'db_upgrade_failed'");
        $this->guest()->get('login.php');

        parent::tearDown();
    }

    /**
     * Go back to the tables of v3.1.9
     */
    private function downgrade(): void
    {
        $this->app->query('DROP TABLE IF EXISTS blocked_files, reports, activity_log, comments, backup_codes, partial_uploads, upload_requests, custom_code');
        $this->app->query('ALTER TABLE files DROP INDEX file_list, DROP INDEX file_tags, DROP INDEX file_expiry, DROP INDEX file_chart, DROP COLUMN request_id, DROP COLUMN sender, DROP COLUMN size, DROP COLUMN short_code, DROP COLUMN tags, DROP COLUMN filename, DROP COLUMN has_password, DROP COLUMN can_expire, DROP COLUMN expiry_days, DROP COLUMN limit_reached_at, DROP COLUMN country');
        $this->app->query('ALTER TABLE roles DROP COLUMN storage_limit, DROP COLUMN max_days');
        $this->app->query('ALTER TABLE users DROP COLUMN session_version');
        $this->app->query('ALTER TABLE pages DROP COLUMN in_menu');
        $this->app->query("DELETE FROM settings WHERE setting_key IN ('db_version', 'log_days', 'db_upgrade_failed', 'requests_status')");
    }

    private function setDatabaseUser(?string $permissions): void
    {
        if ($permissions === null) {
            file_put_contents($this->app->path('config/config.php'), $this->config);
            return;
        }

        $database = $this->app->value('SELECT DATABASE()');

        foreach (['%', 'localhost'] as $host) {
            $this->app->query("CREATE USER IF NOT EXISTS 'uploady_limited'@'{$host}' IDENTIFIED BY 'Limited-1'");
            $this->app->query("GRANT {$permissions} ON `{$database}`.* TO 'uploady_limited'@'{$host}'");
        }

        file_put_contents($this->app->path('config/config.php'), preg_replace(
            ['/^define\("DB_USER".*$/m', '/^define\("DB_PASS".*$/m'],
            ['define("DB_USER", "uploady_limited");', 'define("DB_PASS", "Limited-1");'],
            $this->config
        ));
    }

    private function version(): ?string
    {
        return $this->app->value("SELECT setting_value FROM settings WHERE setting_key = 'db_version'") ?: null;
    }

    public function testInstallerCreatesTheWholeDatabase(): void
    {
        $source = file_get_contents($this->app->path('logic/installLogic.php'));

        self::assertLessThan(strpos($source, 'environment.php"', strpos($source, 'Enable Production Mode')), strpos($source, 'new Uploady\DatabaseUpgrade'));
    }

    public function testDatabaseOfTheLastReleaseIsUpgraded(): void
    {
        $id = $this->loggedInUser('bob')->upload('old.txt', 'old')->json('file_id');
        $this->downgrade();

        self::assertSame(200, $this->guest()->get("download.php?file_id={$id}")->status);
        self::assertSame('20', $this->version());
        self::assertSame(3, (int) $this->app->value('SELECT size FROM files'));
        self::assertSame('365', $this->app->value("SELECT setting_value FROM settings WHERE setting_key = 'log_days'"));
        self::assertSame(3, (int) $this->app->value('SELECT COUNT(*) FROM pages WHERE in_menu = 1'));

        foreach (['index.php', 'users/view.php', 'reports/view.php', 'activity/view.php', 'files/blocked.php', 'roles/view.php'] as $page) {
            self::assertSame(200, $this->admin()->get("admin/{$page}")->status, $page);
        }
    }

    public function testMissingPermissionsAreExplained(): void
    {
        $bob = $this->loggedInUser('bob');
        $this->downgrade();
        $this->setDatabaseUser('SELECT, INSERT, UPDATE, DELETE');

        // The website still works
        self::assertSame(200, $this->guest()->get('login.php')->status);
        $upload = $bob->upload('new.txt', 'new');
        self::assertSame(200, $upload->status);
        self::assertSame(200, $bob->get('index.php')->status);
        self::assertSame(200, $bob->get('profile/my_files.php')->status);
        self::assertStringNotContainsString('denied', $bob->get('index.php')->body);
        self::assertSame(200, $this->guest()->get('download.php?file_id=' . $upload->json('file_id'))->status);

        $admin = $this->admin();
        $response = $admin->get('admin/users/view.php');
        self::assertSame(503, $response->status);
        self::assertStringContainsString('</html>', $response->body);
        self::assertStringContainsString('command denied', $response->body);
        self::assertSame(503, $admin->get('admin/settings/view.php')->status);
        self::assertSame('index.php', $bob->get('admin/index.php')->location, 'Only admins see the message');

        // Run the SQL code from the page, as an admin would do it
        preg_match('#<textarea[^>]*>(.*?)</textarea>#s', $response->body, $sql);
        $queries = array_filter(array_map('trim', explode("\n", html_entity_decode($sql[1], ENT_QUOTES))));
        self::assertGreaterThan(6, count($queries));
        array_map(fn($query) => $this->app->query(rtrim($query, ';')), $queries);

        self::assertSame(200, $admin->get('admin/users/view.php')->status, 'No permission is needed after that');
        self::assertSame('20', $this->version());
        self::assertSame(3, (int) $this->app->value('SELECT size FROM files'));
        self::assertSame(3, (int) $this->app->value('SELECT COUNT(*) FROM pages WHERE in_menu = 1'));
        self::assertNull($this->app->value("SELECT setting_value FROM settings WHERE setting_key = 'db_upgrade_failed'") ?: null);
        $this->app->ignoreErrors();
    }

    public function testPermissionsFromTheReadmeAreEnough(): void
    {
        $this->downgrade();
        $this->setDatabaseUser('SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX');

        self::assertSame(200, $this->admin()->get('admin/index.php')->status);
        self::assertSame('20', $this->version());
    }

    public function testNewPermissionsWorkAtOnce(): void
    {
        $this->downgrade();
        $this->setDatabaseUser('SELECT, INSERT, UPDATE, DELETE');
        $admin = $this->admin();
        self::assertSame(503, $admin->get('admin/index.php')->status);

        // Open connections of PHP still have the old permissions
        $this->setDatabaseUser('CREATE, ALTER, INDEX');
        self::assertSame(200, $admin->get('admin/index.php')->status);
        $this->app->ignoreErrors();
    }

    public function testVisitorsDoNotRepeatAFailedUpgradeAllTheTime(): void
    {
        $this->downgrade();
        $this->setDatabaseUser('SELECT, INSERT, UPDATE, DELETE');
        $this->guest()->get('login.php');
        $this->setDatabaseUser(null);

        $this->guest()->get('login.php');
        self::assertNull($this->version());

        $this->app->query("UPDATE settings SET setting_value = ? WHERE setting_key = 'db_upgrade_failed'", [time() - 400]);
        $this->guest()->get('login.php');
        self::assertSame('20', $this->version());
        $this->app->ignoreErrors();
    }
}
