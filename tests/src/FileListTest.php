<?php

namespace Uploady\Tests;

use Uploady\Tests\Support\Browser;
use Uploady\Tests\Support\TestCase;

/**
 * Search, filters and order of the file lists. They use columns that the database fills,
 * and they must also work without them
 */
final class FileListTest extends TestCase
{
    /** @var array<string, string> name => id */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->guest()->get('login.php');
    }

    protected function tearDown(): void
    {
        $this->app->query("DELETE FROM settings WHERE setting_key = 'db_upgrade_failed'");
        $this->app->query("UPDATE settings SET setting_value = '12' WHERE setting_key = 'db_version'");
        $this->guest()->get('login.php');

        parent::tearDown();
    }

    private function addFiles(): Browser
    {
        $bob = $this->loggedInUser('bob');
        $names = ['Budget 100%.txt', "\u{CA}tre r\u{E9}sum\u{E9}.txt", 'a_b.csv', 'aXb.txt', "\u{62A}\u{642}\u{631}\u{64A}\u{631}.md", 'budget old.json'];

        foreach ($names as $i => $name) {
            $this->files[$name] = $bob->upload($name, "file {$i}")->json('file_id');
            $this->app->query('UPDATE files SET uploaded_at = ?, downloads = ? WHERE file_id = ?', [
                date('Y-m-d H:i:s', time() - 86400 * $i), [5, 0, 30, null, 7, 7][$i], $this->files[$name],
            ]);
        }

        $bob->submit('actions/update_file.php?action=password', ['file_id' => $this->files['a_b.csv'], 'password' => 'secret123'], 'index.php');
        $bob->submit('actions/update_file.php?action=tags', ['file_id' => $this->files['aXb.txt'], 'tags' => 'work'], 'index.php');
        $this->app->query('UPDATE files SET is_banned = 1 WHERE file_id = ?', [$this->files['budget old.json']]);
        $this->loggedInUser('eve')->upload('budget eve.txt', 'eve');

        return $bob;
    }

    /**
     * Get the names in a list
     */
    private function names(Browser $browser, string $page): array
    {
        $response = $browser->get($page);
        self::assertSame(200, $response->status, $page);
        preg_match_all('/id="row_([0-9a-f]{64})"/', $response->body, $matches);
        $names = array_flip($this->files);

        return array_map(fn($id) => $names[$id] ?? 'eve', $matches[1]);
    }

    private function assertLists(Browser $bob, Browser $admin): void
    {
        [$budget, $resume, $a_b, $axb, $arabic, $old] = array_keys($this->files);
        $all = [$budget, $resume, $a_b, $axb, $arabic, $old];
        $list = 'profile/my_files.php?';

        self::assertSame($all, $this->names($bob, $list));
        self::assertSame(array_reverse($all), $this->names($bob, "{$list}sort=uploaded&order=asc"));
        self::assertSame([$budget, $old], $this->names($bob, "{$list}search=BUDGET"));
        self::assertSame([$budget], $this->names($bob, "{$list}search=" . urlencode('100%')));
        self::assertSame([$resume], $this->names($bob, "{$list}search=resume"), 'Accents do not matter');
        self::assertSame([$a_b], $this->names($bob, "{$list}search=a_b"));
        self::assertSame([$arabic], $this->names($bob, "{$list}search=" . urlencode("\u{642}\u{631}")));
        self::assertSame([], $this->names($bob, "{$list}search=" . urlencode("' OR 1=1 -- ")));
        self::assertSame([$a_b, $axb, $budget, $old, $resume, $arabic], $this->names($bob, "{$list}sort=name"));
        self::assertSame([$a_b, $old, $arabic, $budget], array_slice($this->names($bob, "{$list}sort=downloads&order=desc"), 0, 4), 'The newest upload is first');
        self::assertSame([$axb], $this->names($bob, "{$list}tag=work"));
        self::assertSame([], $this->names($bob, "{$list}tag=work&search=budget"));
        self::assertSame([], $this->names($bob, "{$list}type=image"));
        self::assertSame($all, $this->names($bob, "{$list}type=document"));

        $list = 'admin/files/view.php?';
        self::assertCount(7, $this->names($admin, $list));
        self::assertCount(7, $this->names($admin, "{$list}sort=owner"));
        self::assertSame('eve', $this->names($admin, "{$list}sort=owner&order=desc")[0]);
        self::assertCount(3, $this->names($admin, "{$list}search=budget"));
        self::assertSame('eve', $this->names($admin, "{$list}search=budget&sort=owner&order=desc")[0]);
        self::assertSame([$resume], $this->names($admin, "{$list}search={$this->files[$resume]}"), 'The id of a file');
        self::assertSame([$a_b], $this->names($admin, "{$list}status=protected"));
        self::assertSame([$old], $this->names($admin, "{$list}status=blocked"));
        self::assertSame([$old], $this->names($admin, "{$list}status=blocked&search=budget&type=document&sort=name"));
        self::assertCount(6, $this->names($admin, "{$list}user={$this->user('bob', 'id')}"));
    }

    public function testListsWithTheFastColumns(): void
    {
        $bob = $this->addFiles();
        self::assertCount(8, $this->app->query("SHOW INDEX FROM files WHERE Key_name IN ('file_list', 'file_tags')"));
        $this->assertLists($bob, $this->admin());
    }

    /**
     * For example because the database user is not allowed to change tables
     */
    public function testListsWithoutTheFastColumns(): void
    {
        $bob = $this->addFiles();
        $admin = $this->admin();
        $this->app->query('ALTER TABLE files DROP INDEX file_list, DROP INDEX file_tags, DROP INDEX file_expiry, DROP INDEX file_chart');
        $this->assertLists($bob, $admin);
        $this->app->query('ALTER TABLE files DROP COLUMN filename, DROP COLUMN has_password, DROP COLUMN can_expire, DROP COLUMN expiry_days, DROP COLUMN limit_reached_at, DROP COLUMN country');
        $this->assertLists($bob, $admin);
        self::assertSame(200, $admin->get('admin/index.php')->status);
    }

    public function testColumnsFollowTheData(): void
    {
        $bob = $this->addFiles();
        $id = $this->files['aXb.txt'];
        $value = fn($column) => $this->app->value("SELECT {$column} FROM files WHERE file_id = ?", [$id]);

        self::assertSame(['aXb.txt', 0, 0], [$value('filename'), (int) $value('has_password'), (int) $value('can_expire')]);

        $bob->submit('actions/update_file.php?action=password', ['file_id' => $id, 'password' => 'secret123'], 'index.php');
        $bob->submit('actions/update_file.php?action=delete_settings', ['file_id' => $id, 'days' => 3, 'downloads' => 0], 'index.php');
        self::assertSame([1, 1], [(int) $value('has_password'), (int) $value('can_expire')]);

        $bob->submit('actions/update_file.php?action=password', ['file_id' => $id, 'remove' => 1], 'index.php');
        self::assertSame(0, (int) $value('has_password'));
    }

    public function testStrangeDataDoesNotStopTheUpgrade(): void
    {
        $this->addFiles();
        $this->app->query('ALTER TABLE files DROP INDEX file_list, DROP INDEX file_tags, DROP INDEX file_expiry, DROP INDEX file_chart, DROP COLUMN filename, DROP COLUMN has_password, DROP COLUMN can_expire, DROP COLUMN expiry_days, DROP COLUMN limit_reached_at, DROP COLUMN country');
        $rows = ['not json', '{"filename":null}', '{"filename":123}', '{}', '{"filename":"' . str_repeat('x', 400) . '.txt"}', '{"filename":"\ud83d\udc4d.txt"}'];

        foreach (array_values($this->files) as $i => $id) {
            $this->app->query("UPDATE files SET file_data = ?, user_data = ? WHERE file_id = ?", [$rows[$i], ['', 'x', '{"country":null}', '{"country":"A long name of a country"}', '[]', '{"country":"US"}'][$i], $id]);
        }

        $this->app->query("UPDATE settings SET setting_value = '12' WHERE setting_key = 'db_version'");
        $this->guest()->get('login.php');

        self::assertSame('20', $this->app->value("SELECT setting_value FROM settings WHERE setting_key = 'db_version'"));
        self::assertSame(255, mb_strlen($this->app->value('SELECT filename FROM files WHERE file_id = ?', [array_values($this->files)[4]])));
        self::assertStringContainsString('United States', $this->admin()->get('admin/index.php')->body);
    }
}
