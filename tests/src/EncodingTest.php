<?php

namespace Uploady\Tests;

use Uploady\Tests\Support\TestCase;

/**
 * Texts of websites whose database server has an old default encoding
 *
 * init_connect gives every new connection this encoding, but not the one of root. So
 * Uploady uses its own database user here.
 */
final class EncodingTest extends TestCase
{
    private const ARABIC = "\u{645}\u{631}\u{62D}\u{628}\u{627} \u{641}\u{647}\u{62F}";

    private string $config = '';

    /**
     * PHP keeps connections open, so every test needs another user
     */
    private static int $user = 0;

    protected function setUp(): void
    {
        parent::setUp();

        self::$user++;

        $this->config = file_get_contents($this->app->path('config/config.php'));
        $this->guest()->get('login.php');
        $this->app->query('DELETE FROM comments');
    }

    protected function tearDown(): void
    {
        $this->app->query("SET GLOBAL init_connect = ''");
        file_put_contents($this->app->path('config/config.php'), $this->config);
        $this->app->query("DROP USER IF EXISTS 'uploady_old" . self::$user . "'@'%'");
        $this->app->query("DROP USER IF EXISTS 'uploady_old" . self::$user . "'@'localhost'");
        $this->app->query("DELETE FROM settings WHERE setting_key = 'db_upgrade_failed'");
        $this->app->query("UPDATE settings SET setting_value = 'Uploady' WHERE setting_key = 'website_name'");
        $this->app->query("UPDATE roles SET title = 'Guest' WHERE id = 2");
        $this->guest()->get('login.php');

        parent::tearDown();
    }

    /**
     * Go back to the version before the texts were converted
     */
    private function useOldServer(string $permissions = 'ALL', string $charset = 'latin1'): void
    {
        $this->app->query("UPDATE settings SET setting_value = '11' WHERE setting_key = 'db_version'");
        $this->grant($permissions);
        $this->app->query("SET GLOBAL init_connect = 'SET NAMES {$charset}'");

        file_put_contents($this->app->path('config/config.php'), preg_replace(
            ['/^define\("DB_USER".*$/m', '/^define\("DB_PASS".*$/m'],
            ['define("DB_USER", "uploady_old' . self::$user . '");', 'define("DB_PASS", "Old-server-1");'],
            $this->config
        ));
    }

    private function grant(string $permissions): void
    {
        $database = $this->app->value('SELECT DATABASE()');
        $user = 'uploady_old' . self::$user;

        foreach (['%', 'localhost'] as $host) {
            $this->app->query("CREATE USER IF NOT EXISTS '{$user}'@'{$host}' IDENTIFIED BY 'Old-server-1'");
            $this->app->query("GRANT {$permissions} ON `{$database}`.* TO '{$user}'@'{$host}'");
        }
    }

    /**
     * Get a text as the old version stored it: every byte is a character
     */
    private function broken(string $text): string
    {
        return $this->app->value('SELECT CONVERT(CAST(? AS BINARY) USING latin1)', [$text]);
    }

    private function addComment(string $file, string $username, string $text): void
    {
        $this->app->query('INSERT INTO comments (file_id, user_id, text) VALUES (?, ?, ?)', [$file, $this->user($username, 'id'), $text]);
    }

    private function comments(): array
    {
        return array_column($this->app->query('SELECT text FROM comments ORDER BY id'), 'text');
    }

    public function testNewTextsAreStoredAsUtf8(): void
    {
        $this->useOldServer();
        $bob = $this->loggedInUser('bob');
        $id = $bob->upload()->json('file_id');
        $text = self::ARABIC . " A\u{F1}o \u{1F44D}";
        $bob->submit('actions/comment.php', ['file_id' => $id, 'text' => $text], 'index.php');

        self::assertSame([$text], $this->comments());
        self::assertStringContainsString($text, $this->guest()->get("download.php?file_id={$id}")->body);
        self::assertSame('20', $this->app->value("SELECT setting_value FROM settings WHERE setting_key = 'db_version'"));
    }

    public function testBrokenTextsAreRepaired(): void
    {
        $id = $this->loggedInUser('bob')->upload()->json('file_id');
        $texts = [
            self::ARABIC, "A\u{F1}o", "\u{41F}\u{440}\u{438}\u{432}\u{435}\u{442}", "\u{1F44D} ok",
            // All bytes that have no character in Windows-1252
            "\u{641}\u{64D}\u{64F}\u{650}\u{65D}", 'plain', str_repeat(self::ARABIC . "\n", 80),
        ];

        foreach ($texts as $text) {
            $this->addComment($id, 'bob', $this->broken($text));
        }

        // The installer always used the right encoding
        $correct = ["M\u{FC}ller", self::ARABIC, "\u{20AC} 5", "\u{1F600}"];

        foreach ($correct as $text) {
            $this->addComment($id, 'bob', $text);
        }

        $this->app->query("UPDATE settings SET setting_value = ? WHERE setting_key = 'website_name'", [$this->broken(self::ARABIC)]);
        $this->app->query('UPDATE roles SET title = ? WHERE id = 2', [$this->broken("Invit\u{E9}")]);
        $this->app->query('UPDATE files SET tags = ?', [$this->broken('["' . self::ARABIC . '"]')]);
        $this->useOldServer();

        self::assertStringContainsString(self::ARABIC, $this->guest()->get('login.php')->body);
        self::assertSame([...$texts, ...$correct], $this->comments());
        self::assertSame(self::ARABIC, $this->app->value("SELECT setting_value FROM settings WHERE setting_key = 'website_name'"));
        self::assertSame("Invit\u{E9}", $this->app->value('SELECT title FROM roles WHERE id = 2'));
        self::assertSame('["' . self::ARABIC . '"]', $this->app->value('SELECT tags FROM files'));

        // A second attempt does not change anything
        $this->app->query("UPDATE settings SET setting_value = '11' WHERE setting_key = 'db_version'");
        $this->guest()->get('login.php');
        self::assertSame([...$texts, ...$correct], $this->comments());
    }

    /**
     * The texts must be readable before, during and after a failed upgrade
     */
    public function testTextsAreReadableIfTheUpgradeFails(): void
    {
        $bob = $this->loggedInUser('bob');
        $id = $bob->upload()->json('file_id');
        $this->addComment($id, 'bob', $this->broken(self::ARABIC));
        $this->app->query('ALTER TABLE files DROP COLUMN size');
        $this->useOldServer('SELECT, INSERT, UPDATE, DELETE');

        self::assertStringContainsString(self::ARABIC, $this->guest()->get("download.php?file_id={$id}")->body);
        self::assertSame('11', $this->app->value("SELECT setting_value FROM settings WHERE setting_key = 'db_version'"));

        // The new text is written in the old way too
        $bob->submit('actions/comment.php', ['file_id' => $id, 'text' => "\u{1F44D} neu"], 'index.php');
        self::assertSame([$this->broken(self::ARABIC), $this->broken("\u{1F44D} neu")], $this->comments());
        self::assertStringContainsString("\u{1F44D} neu", $this->guest()->get("download.php?file_id={$id}")->body);

        $this->grant('ALTER, CREATE, INDEX');
        self::assertSame(200, $this->admin()->get('admin/index.php')->status);
        self::assertSame([self::ARABIC, "\u{1F44D} neu"], $this->comments());
        self::assertStringContainsString("\u{1F44D} neu", $this->guest()->get("download.php?file_id={$id}")->body);
        $this->app->ignoreErrors();
    }

    /**
     * Some databases were created with the old encoding, so also the tables have it
     */
    public function testTablesAreConverted(): void
    {
        $bob = $this->loggedInUser('bob');
        $id = $bob->upload()->json('file_id');

        $this->app->query('ALTER TABLE files DROP INDEX file_list, DROP INDEX file_tags, DROP INDEX file_expiry, DROP INDEX file_chart, DROP COLUMN filename, DROP COLUMN has_password, DROP COLUMN can_expire, DROP COLUMN expiry_days, DROP COLUMN limit_reached_at, DROP COLUMN country');

        foreach (['users', 'files', 'settings', 'pages', 'languages', 'pages_translation', 'roles'] as $table) {
            $this->app->query("ALTER TABLE {$table} CONVERT TO CHARACTER SET latin1");
        }

        $this->app->query('ALTER TABLE files MODIFY short_code CHAR(10) CHARACTER SET ascii COLLATE ascii_bin NULL, MODIFY tags TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL');

        $this->app->query('UPDATE roles SET title = ? WHERE id = 2', [$this->broken(self::ARABIC)]);
        $code = $this->app->value('SELECT short_code FROM files');
        $this->useOldServer();
        $this->guest()->get('login.php');

        self::assertSame(self::ARABIC, $this->app->value('SELECT title FROM roles WHERE id = 2'));
        self::assertSame([], $this->app->query(
            "SELECT table_name, column_name FROM information_schema.columns WHERE table_schema = DATABASE()
             AND character_set_name <> 'utf8mb4' AND column_name <> 'short_code' AND table_name NOT IN ('rate_limits', 'partial_uploads', 'upload_requests')"
        ));
        self::assertSame(1, (int) $this->app->value(
            "SELECT COUNT(DISTINCT collation_name) FROM information_schema.columns WHERE table_schema = DATABASE()
             AND table_name IN ('users', 'files') AND column_name IN ('user_id', 'file_data')"
        ));

        // Capital letters still matter, and there is only one index
        self::assertSame('ascii_bin', $this->app->value("SELECT collation_name FROM information_schema.columns WHERE table_schema = DATABASE() AND column_name = 'short_code'"));
        self::assertSame('utf8mb4_bin', $this->app->value("SELECT collation_name FROM information_schema.columns WHERE table_schema = DATABASE() AND column_name = 'tags'"));
        self::assertCount(1, $this->app->query("SHOW INDEX FROM files WHERE Column_name = 'short_code'"));
        self::assertStringContainsString($id, $this->guest()->get("?f={$code}")->location);
        self::assertSame(200, $this->admin()->get('admin/users/view.php')->status);
        self::assertSame(200, $this->admin()->get('admin/files/view.php')->status);
    }

    public function testHealthyWebsitesAreNotChanged(): void
    {
        $id = $this->loggedInUser('bob')->upload()->json('file_id');
        $texts = [$this->broken("\u{E9}"), self::ARABIC];
        array_map(fn($text) => $this->addComment($id, 'bob', $text), $texts);
        $this->useOldServer('ALL', 'utf8mb4');
        $this->guest()->get('login.php');

        self::assertSame('20', $this->app->value("SELECT setting_value FROM settings WHERE setting_key = 'db_version'"));
        self::assertSame($texts, $this->comments());
    }

    public function testNameThatExistsAlreadyDoesNotStopTheUpgrade(): void
    {
        $this->createUser('muller');
        $this->createUser('other');
        $id = $this->loggedInUser('bob')->upload()->json('file_id');
        $this->addComment($id, 'bob', $this->broken(self::ARABIC));
        $this->app->query('UPDATE users SET username = ? WHERE username = ?', [$this->broken("m\u{FC}ller"), 'other']);
        $this->useOldServer();
        $this->guest()->get('login.php');

        self::assertSame('20', $this->app->value("SELECT setting_value FROM settings WHERE setting_key = 'db_version'"));
        self::assertSame([self::ARABIC], $this->comments());
        self::assertSame("müller2", $this->app->value("SELECT username FROM users WHERE email = 'other@example.com'"));
        self::assertSame('index.php', $this->guest()->login("müller2")->location);
        self::assertSame('index.php', $this->guest()->login('muller')->location);
        $this->app->ignoreErrors();
    }
}
