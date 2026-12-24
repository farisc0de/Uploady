<?php

namespace Uploady\Tests;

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
}
