<?php

namespace Uploady\Tests;

use CURLFile;
use CURLStringFile;
use Uploady\Tests\Support\Browser;
use Uploady\Tests\Support\TestCase;

final class StorageTest extends TestCase
{
    private const GIF = '47494638396101000100800000000000ffffff21f90401000000002c00000000010001000002024401003b';

    protected function setUp(): void
    {
        parent::setUp();

        // The first request after the installation adds the columns
        $this->guest()->get('login.php');
    }

    protected function tearDown(): void
    {
        $this->app->query("UPDATE roles SET storage_limit = ''");
        $this->app->query('DELETE FROM roles WHERE id > 3');

        parent::tearDown();
    }

    private function limit(string $limit, int $role = 1): void
    {
        $this->app->query('UPDATE roles SET storage_limit = ? WHERE id = ?', [$limit, $role]);
    }

    private function kilobytes(int $count): string
    {
        // Some versions of PHP do not detect a single repeated letter as text
        return substr(str_repeat("This is a line of a text file.\n", 34 * $count), 0, $count * 1024);
    }

    public function testUploadsStopAtTheLimit(): void
    {
        $this->limit('10 KB');
        $bob = $this->loggedInUser('bob');

        self::assertSame(200, $bob->upload('1.txt', $this->kilobytes(6))->status);
        $response = $bob->upload('2.txt', $this->kilobytes(5));
        self::assertSame(400, $response->status);
        self::assertStringContainsString('You have 4 KB left', $response->json('error'));
        self::assertSame(200, $bob->upload('3.txt', $this->kilobytes(4))->status, 'The limit itself can be used');

        self::assertSame(2, $this->countFiles());
        self::assertCount(2, $this->filesOnDisk('bob'));
        self::assertSame(10240, (int) $this->app->value('SELECT SUM(size) FROM files'));

        // Other users have their own space
        self::assertSame(200, $this->loggedInUser('eve')->upload('4.txt', $this->kilobytes(9))->status);
    }

    public function testNothingIsLimitedByDefault(): void
    {
        $bob = $this->loggedInUser('bob');
        $response = $bob->upload('1.txt', $this->kilobytes(300));

        self::assertSame(200, $response->status);
        self::assertNull($response->json('storage')['free']);
        self::assertStringContainsString('300 KB used', $bob->get('profile/my_files.php')->body);
        self::assertStringNotContainsString('data-storage-text', $bob->get('index.php')->body);
    }

    public function testDeletingAFileMakesRoom(): void
    {
        $this->limit('10 KB');
        $bob = $this->loggedInUser('bob');
        $id = $bob->upload('1.txt', $this->kilobytes(8))->json('file_id');
        self::assertSame(400, $bob->upload('2.txt', $this->kilobytes(8))->status);

        $storage = $bob->submit('actions/delete_file.php', ['file_id' => $id], 'index.php')->json('storage');
        self::assertSame([10240, 0, '0 B of 10 KB used'], [$storage['free'], $storage['percent'], $storage['text']]);
        self::assertSame(200, $bob->upload('2.txt', $this->kilobytes(8))->status);
    }

    public function testExpiredFilesAreDeletedToMakeRoom(): void
    {
        $this->limit('10 KB');
        $bob = $this->loggedInUser('bob');
        $old = $bob->upload('old.txt', $this->kilobytes(8))->json('file_id');
        $this->app->query("UPDATE files SET uploaded_at = '2020-01-01', file_settings = '{\"delete_at\":{\"downloads\":0,\"days\":3}}'");

        self::assertSame(200, $bob->upload('new.txt', $this->kilobytes(8))->status);
        self::assertSame(0, (int) $this->app->value('SELECT COUNT(*) FROM files WHERE file_id = ?', [$old]));
        self::assertCount(1, $this->filesOnDisk('bob'));

        // A file that is only old stays
        $this->app->query("UPDATE files SET uploaded_at = '2020-01-01'");
        self::assertSame(400, $bob->upload('more.txt', $this->kilobytes(8))->status);
        self::assertSame(1, $this->countFiles());
    }

    public function testAllGuestsShareTheirLimit(): void
    {
        $this->setting('public_upload', '1');
        $this->limit('10 KB', 2);
        $this->loggedInUser('bob')->upload('bob.txt', $this->kilobytes(9));

        self::assertSame(200, $this->guest()->upload('1.txt', $this->kilobytes(8))->status, 'Files of users do not count');
        $response = $this->guest()->upload('2.txt', $this->kilobytes(8));
        self::assertSame(400, $response->status, 'A new session must not give new space');
        self::assertStringContainsString('storage for guests is full', $response->json('error'));
        self::assertStringNotContainsString('data-storage-text', $this->guest()->get('index.php')->body, 'Guests do not see what others use');
    }

    public function testApiHasTheSameLimit(): void
    {
        $this->limit('10 KB');
        $this->createUser('bob');
        $upload = fn(int $size) => $this->guest()->post(
            'api/upload',
            ['file' => new CURLStringFile($this->kilobytes($size), 'api.txt', 'text/plain')],
            ['X-API-KEY: ' . $this->user('bob', 'api_key')]
        );

        self::assertStringContainsString('"filesize":"8.00 KB"', $upload(8)->body);
        self::assertStringContainsString('You have 2 KB left', $upload(8)->body);
        self::assertSame(1, $this->countFiles());
        self::assertSame(8192, (int) $this->app->value('SELECT size FROM files'));
        self::assertCount(1, $this->filesOnDisk('bob'));
    }

    public function testParallelUploadsCannotUseTheSameSpace(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            self::markTestSkipped('The test server of PHP only runs one request at a time on Windows');
        }

        $this->limit('100 KB');
        $this->createUser('bob');
        $key = $this->user('bob', 'api_key');
        $file = tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($file, $this->kilobytes(40));
        $multi = curl_multi_init();

        for ($i = 0; $i < 8; $i++) {
            $curl = curl_init("{$this->app->url}/api/upload");
            curl_setopt_array($curl, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POSTFIELDS => ['file' => new CURLFile($file, 'text/plain', "{$i}.txt")],
                CURLOPT_HTTPHEADER => ["X-API-KEY: {$key}"],
            ]);
            curl_multi_add_handle($multi, $curl);
        }

        do {
            curl_multi_exec($multi, $running);
            curl_multi_select($multi);
        } while ($running);

        unlink($file);
        self::assertSame(2, $this->countFiles());
        self::assertCount(2, $this->filesOnDisk('bob'), 'Every file needs its own name');
    }

    public function testEditedImageCannotGrowOverTheLimit(): void
    {
        $this->limit('10 KB');
        $bob = $this->loggedInUser('bob');
        $image = $bob->upload('image.gif', hex2bin(self::GIF));
        $save = fn(int $size) => $bob->post('actions/update_file.php?action=edit_image', [
            'csrf' => $bob->token('index.php'),
            'file' => new CURLStringFile(hex2bin(self::GIF) . $this->kilobytes($size), $image->json('filehash'), 'image/gif'),
        ]);

        self::assertSame(200, $save(9)->status);
        self::assertSame(9 * 1024 + strlen(self::GIF) / 2, (int) $this->app->value('SELECT size FROM files'));
        self::assertSame(400, $save(10)->status);
        self::assertSame(200, $save(8)->status, 'It can get smaller');
    }

    public function testLowerLimitKeepsTheFiles(): void
    {
        $bob = $this->loggedInUser('bob');
        $bob->upload('1.txt', $this->kilobytes(20));
        $this->limit('10 KB');

        $page = $bob->get('profile/my_files.php')->body;
        self::assertStringContainsString('20 KB of 10 KB used', $page);
        self::assertStringContainsString('data-full="1"', $page);
        self::assertStringContainsString('data-free="0"', $bob->get('index.php')->body);
        self::assertSame(400, $bob->upload('2.txt', 'x')->status);
        self::assertSame(1, $this->countFiles());
    }

    public function testAdminsSetTheLimit(): void
    {
        $admin = $this->admin();
        $save = fn(mixed $limit) => $admin->submit('admin/roles/actions/update.php', ['id' => 1, 'role_name' => 'User', 'size_limit' => '150 MB', 'storage_limit' => $limit], 'admin/roles/edit.php?id=1')->location;
        $stored = fn() => $this->app->value('SELECT storage_limit FROM roles WHERE id = 1');

        self::assertStringContainsString('msg=role_updated', $save(' 5 GB '));
        self::assertSame('5 GB', $stored());

        foreach (['a lot', '-1 GB', '0', '5 XB', ['5 GB']] as $limit) {
            self::assertStringContainsString('msg=invalid_size', $save($limit));
        }

        self::assertSame('5 GB', $stored());
        self::assertStringContainsString('5 GB', $admin->get('admin/roles/view.php')->body);
        $save('');
        self::assertSame('', $stored());

        $admin->submit('admin/roles/new.php', ['role_name' => 'Team', 'size_limit' => '1 GB', 'storage_limit' => '20 GB'], 'admin/roles/new.php');
        self::assertSame('20 GB', $this->app->value("SELECT storage_limit FROM roles WHERE title = 'Team'"));
    }

    public function testAdminsSeeTheUsage(): void
    {
        $this->limit('10 KB');
        $this->loggedInUser('bob')->upload('1.txt', $this->kilobytes(9) . str_repeat('a', 512));
        $this->loggedInUser('eve')->upload('2.txt', $this->kilobytes(2));
        $admin = $this->admin();

        $page = $admin->get('admin/users/view.php?sort=storage&order=desc')->body;
        self::assertStringContainsString('9.5 KB / 10 KB', $page);
        self::assertLessThan(strpos($page, 'eve@example.com'), strpos($page, 'bob@example.com'));
        self::assertStringContainsString('9.5 KB of 10 KB used', $admin->get('admin/users/edit.php?id=' . $this->user('bob', 'id'))->body);
        self::assertStringContainsString('11.5 KB', $admin->get('admin/index.php')->body);
    }

    public function testUpgradeReadsTheSizeOfOldFiles(): void
    {
        $bob = $this->loggedInUser('bob');
        $sizes = ['36.00 B' => 36, '1.50 KB' => 1536, '2.25 MB' => 2359296, '1.00 GB' => 1073741824, '0 B' => 0, 'unknown' => 0];

        foreach (array_keys($sizes) as $i => $text) {
            $id = $bob->upload("{$i}.txt", "file {$i}")->json('file_id');
            $data = json_decode($this->app->value('SELECT file_data FROM files WHERE file_id = ?', [$id]), true);
            $this->app->query('UPDATE files SET file_data = ? WHERE file_id = ?', [json_encode(['filesize' => $text] + $data), $id]);
        }

        $this->app->query('ALTER TABLE files DROP COLUMN size');
        $this->app->query('ALTER TABLE roles DROP COLUMN storage_limit');
        $this->app->query("UPDATE settings SET setting_value = '6' WHERE setting_key = 'db_version'");
        $this->guest()->get('login.php');

        self::assertSame(array_values($sizes), array_map('intval', array_column($this->app->query('SELECT size FROM files ORDER BY id'), 'size')));
        self::assertSame('', $this->app->value('SELECT storage_limit FROM roles WHERE id = 1'));
    }
}
