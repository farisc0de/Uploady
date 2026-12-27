<?php

namespace Uploady\Tests;

use Uploady\Tests\Support\App;
use CURLStringFile;
use Uploady\Tests\Support\Response;
use Uploady\Tests\Support\TestCase;

final class ApiTest extends TestCase
{
    private function upload(?string $key, string $route = 'upload', string $name = 'file.txt', string $content = 'content'): Response
    {
        $guest = $this->guest();
        $guest->get('login.php');

        return $guest->post(
            "api/{$route}",
            ['file' => new CURLStringFile($content, $name, 'text/plain')],
            $key === null ? [] : ["X-API-KEY: {$key}"]
        );
    }

    public function testFileCanBeUploadedAndRead(): void
    {
        $this->createUser('bob');

        $response = $this->upload('key-bob');
        self::assertSame(201, $response->status);
        self::assertSame(1, $this->countFiles('bob'));
        self::assertCount(1, $this->filesOnDisk('bob'));

        $file = $this->guest()->get("api/list/{$response->json('file_id')}");
        self::assertSame(200, $file->status);
        self::assertSame($response->json('filename'), $file->json('filename'));

        $private = ['user_id', 'deletelink', 'editlink', 'ip_address', 'country', 'browser', 'os', 'user_data'];
        self::assertSame([], array_intersect($private, array_keys(json_decode($file->body, true))));
        self::assertStringNotContainsString('127.0.0.1"', $file->body, 'The IP address of the uploader');

        self::assertSame(404, $this->guest()->get('api/list/unknown')->status);
    }

    public function testUploadNeedsAValidKey(): void
    {
        $this->createUser('bob', ['is_active' => 0]);

        self::assertSame(400, $this->upload(null)->status);
        self::assertSame(401, $this->upload('wrong')->status);
        self::assertSame(401, $this->upload('key-bob')->status, 'The account is not active');
        self::assertSame(405, $this->upload(null, 'list')->status);
        self::assertSame(0, $this->countFiles());
    }

    public function testKeyOfSeveralAccountsIsRejectedAndReplaced(): void
    {
        $this->createUser('bob', ['api_key' => 'shared']);
        $this->createUser('eve', ['api_key' => 'shared']);

        self::assertSame(401, $this->upload('shared')->status);

        $this->loggedIn('eve');
        self::assertNotSame('shared', $this->user('eve', 'api_key'));
        self::assertSame(201, $this->upload($this->user('eve', 'api_key'))->status);
        self::assertSame(1, $this->countFiles('eve'));
    }

    public function testInvalidUploadIsRejected(): void
    {
        $this->createUser('bob');

        self::assertSame(400, $this->upload('key-bob', name: 'shell.php', content: '<?php echo 1;')->status);

        $response = $this->guest()->post('api/upload', [], ['X-API-KEY: key-bob']);
        self::assertSame(400, $response->status);
        self::assertStringNotContainsString('.php', $response->body, 'The error contains a path of the server');
        self::assertSame(0, $this->countFiles());
    }

    public function testUploadIsBlockedIfTheVirusScannerDoesNotRun(): void
    {
        $this->createUser('bob');
        $this->setting('virus_scanner', '1');

        self::assertSame(503, $this->upload('key-bob')->status);
        self::assertSame([], $this->filesOnDisk('bob'));
    }

    public function testUploadedFileCanBeDeletedOnTheWebsite(): void
    {
        $this->createUser('bob');
        $id = $this->upload('key-bob')->json('file_id');

        $this->loggedIn('bob')->submit('actions/delete_file.php', ['file_id' => $id], 'index.php');

        self::assertSame([], $this->filesOnDisk('bob'));
    }

    public function testKeyCanBeReplaced(): void
    {
        $bob = $this->loggedInUser('bob');
        $this->createUser('eve');
        $old = $this->user('bob', 'api_key');

        self::assertStringContainsString('msg=csrf', $bob->post('profile/actions/api_key.php', ['csrf' => 'x'])->location);
        $bob->get('profile/actions/api_key.php');
        self::assertSame($old, $this->user('bob', 'api_key'));

        self::assertStringContainsString('msg=api_key_replaced', $bob->submit('profile/actions/api_key.php', ['replace' => 1, 'api_password' => App::PASSWORD], 'profile/account.php')->location);
        $new = $this->user('bob', 'api_key');
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $new);
        self::assertStringContainsString($new, $bob->get('profile/account.php?msg=api_key_replaced')->body);
        self::assertSame(401, $this->upload($old)->status);
        self::assertSame(201, $this->upload($new)->status);
        self::assertSame('key-eve', $this->user('eve', 'api_key'), 'Other users keep their key');
        self::assertSame('login.php', $this->guest()->submit('profile/actions/api_key.php')->location);

        // The keys themselves are not recorded
        $entries = $this->app->query("SELECT * FROM activity_log WHERE action = 'account_api_key_replaced'");
        self::assertCount(1, $entries);
        self::assertStringNotContainsString($new, json_encode($entries));
        self::assertStringNotContainsString($old, json_encode($entries));
        $this->app->query("DELETE FROM activity_log WHERE action = 'account_api_key_replaced'");
    }

    public function testApiKeepsTheOriginalName(): void
    {
        $bob = $this->loggedInUser('bob');
        $name = "Invoice \u{E9} #1.txt";
        $response = $this->upload('key-bob', 'upload', $name, 'my invoice');
        $id = $response->json('file_id');

        self::assertSame($name, $response->json('filename'));
        self::assertSame(hash('sha256', 'my invoice'), $response->json('filehash'));
        self::assertSame('text/plain', $response->json('filemime'));
        self::assertMatchesRegularExpression('#/[0-9a-f]{64}\.txt$#', $response->json('directlink'), 'The name on the disk is random');
        self::assertNull($response->json('hash'));

        // The file can be found, opened and deleted
        self::assertStringContainsString('Invoice', $bob->get('profile/my_files.php?search=invoice')->body);
        self::assertSame('my invoice', $this->guest()->get(substr($response->json('directlink'), strlen($this->app->url) + 1))->body);
        self::assertStringContainsString("filename*=UTF-8''Invoice%20%C3%A9%20%231.txt", implode("\n", $this->guest()->headers("file.php?id={$id}&download=1")));

        $bob->submit('actions/delete_file.php', ['file_id' => $id], 'index.php');
        self::assertSame([], $this->filesOnDisk('bob'));
    }

    public function testFieldsAreTheSameForAllFiles(): void
    {
        $bob = $this->loggedInUser('bob');
        $page = $bob->upload('page.txt', 'from the page')->json('file_id');
        $api = $this->upload('key-bob', 'upload', 'api.txt', 'from the api')->json('file_id');

        foreach ([[$page, 'page.txt', 'from the page'], [$api, 'api.txt', 'from the api']] as [$id, $name, $content]) {
            $file = $this->guest()->get("api/list/{$id}");
            self::assertSame([$name, hash('sha256', $content), 'text/plain'], [$file->json('filename'), $file->json('filehash'), $file->json('filemime')]);
            self::assertNull($file->json('user_id'));
        }

        // A file that the API saved before v4.2.1
        $data = json_decode($this->app->value('SELECT file_data FROM files WHERE file_id = ?', [$api]), true);
        $old = ['filename' => $data['filehash'], 'filehash' => $data['hash'], 'filemime' => 'text/plain'] + array_diff_key($data, ['hash' => 1, 'filetype' => 1]);
        $this->app->query('UPDATE files SET file_data = ? WHERE file_id = ?', [json_encode($old), $api]);
        self::assertSame(hash('sha256', 'from the api'), $this->guest()->get("api/list/{$api}")->json('filehash'));
        self::assertSame('from the api', $this->guest()->get(substr($data['directlink'], strlen($this->app->url) + 1))->body);
    }

    /**
     * The tests have no network, so this only checks that the setting is used
     */
    public function testCountryLookupCanBeTurnedOff(): void
    {
        require_once $this->app->path('vendor/autoload.php');
        $_SERVER['REMOTE_ADDR'] = '203.0.113.7';

        try {
            $start = microtime(true);
            self::assertSame('Unknown', \Uploady\DataCollection::fromSettings(['country_status' => '0'])->idendifyCountry());
            self::assertLessThan(0.05, microtime(true) - $start, 'It does not wait for another service');
        } finally {
            unset($_SERVER['REMOTE_ADDR']);
        }

        $admin = $this->admin();
        self::assertStringContainsString('name="country_status"', $admin->get('admin/settings/view.php')->body);
        $admin->submit('admin/settings/actions/edit.php', ['country_status' => '0'], 'admin/settings/view.php');
        self::assertSame('0', $this->app->value("SELECT setting_value FROM settings WHERE setting_key = 'country_status'"));
        self::assertSame(201, $this->upload($this->user('admin', 'api_key'))->status);
        $this->app->query("UPDATE settings SET setting_value = '1' WHERE setting_key = 'country_status'");
    }
}
