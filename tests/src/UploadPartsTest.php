<?php

namespace Uploady\Tests;

use CURLStringFile;
use Uploady\Tests\Support\App;
use Uploady\Tests\Support\Browser;
use Uploady\Tests\Support\Response;
use Uploady\Tests\Support\TestCase;

/**
 * Files that arrive in several parts. PHP only accepts 2 MB at once in the tests
 */
final class UploadPartsTest extends TestCase
{
    private const PART = 1024 * 1024;

    /** @var \WeakMap<Browser, string> */
    private \WeakMap $tokens;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tokens = new \WeakMap();
        $this->guest()->get('login.php');
        $this->app->query('DELETE FROM partial_uploads');
    }

    protected function tearDown(): void
    {
        $this->app->query("UPDATE roles SET storage_limit = '', size_limit = '150 MB' WHERE id = 1");
        $this->app->query('DELETE FROM blocked_files');

        parent::tearDown();
    }

    private function step(Browser $browser, string $step, array $fields = []): Response
    {
        $token = $this->tokens[$browser] ??= $browser->token('index.php');

        return $browser->post('actions/upload_part.php', ['csrf' => $token, 'step' => $step] + $fields);
    }

    private function start(Browser $browser, string $name, int $size, string $resume = ''): Response
    {
        return $this->step($browser, 'start', ['name' => $name, 'size' => $size, 'resume' => $resume]);
    }

    private function sendPart(Browser $browser, string $id, int $offset, string $part): Response
    {
        return $this->step($browser, 'send', ['id' => $id, 'offset' => $offset, 'part' => new CURLStringFile($part, 'blob')]);
    }

    /**
     * Send all parts and return the id of the upload
     */
    private function sendAll(Browser $browser, string $name, string $content): string
    {
        $id = $this->start($browser, $name, strlen($content))->json('id');

        foreach (str_split($content, self::PART) as $i => $part) {
            self::assertSame(200, $this->sendPart($browser, $id, $i * self::PART, $part)->status);
        }

        return $id;
    }

    private function text(float $megabytes): string
    {
        // PHP 8.2 does not see a text if all lines repeat with a length of 32 bytes
        return substr(str_repeat("One line of text in a large file.\n", 1 + (int) ($megabytes * 32768)), 0, (int) ($megabytes * self::PART));
    }

    private function partialFiles(): array
    {
        return array_map('basename', glob($this->app->path('uploads/partial/*.part')));
    }

    private function countPartial(): int
    {
        return (int) $this->app->value('SELECT COUNT(*) FROM partial_uploads');
    }

    public function testFileCanBeLargerThanTheLimitOfPhp(): void
    {
        $bob = $this->loggedInUser('bob');
        $content = $this->text(4.5);
        self::assertSame(400, $bob->upload('large.txt', $content)->status, 'It does not fit in one request');

        $id = $this->sendAll($bob, "R\u{E9}sum\u{E9} #1.txt", $content);
        self::assertSame(["{$id}.part"], $this->partialFiles());
        $response = $this->step($bob, 'finish', ['id' => $id]);

        self::assertSame(200, $response->status);
        self::assertSame("R\u{E9}sum\u{E9} #1.txt", $response->json('filename'));
        self::assertSame(hash('sha256', $content), $response->json('hash'));
        self::assertNotEmpty($response->json('shortlink'));
        self::assertArrayHasKey('text', $response->json('storage'));
        self::assertSame(strlen($content), (int) $this->app->value('SELECT size FROM files'));
        self::assertSame([], $this->partialFiles());
        self::assertSame($content, $this->guest()->get(substr($response->json('directlink'), strlen($this->app->url) + 1))->body);
    }

    public function testLostAnswerDoesNotRepeatAPart(): void
    {
        $bob = $this->loggedInUser('bob');
        $content = $this->text(2.5);
        $parts = str_split($content, self::PART);
        $id = $this->start($bob, 'a.txt', strlen($content))->json('id');
        self::assertSame(self::PART, $this->sendPart($bob, $id, 0, $parts[0])->json('offset'));

        $again = $this->sendPart($bob, $id, 0, $parts[0]);
        self::assertSame([409, self::PART], [$again->status, $again->json('offset')]);
        self::assertSame(409, $this->sendPart($bob, $id, 2 * self::PART, $parts[2])->status, 'A part is missing');
        self::assertSame(409, $this->step($bob, 'finish', ['id' => $id])->status);

        $this->sendPart($bob, $id, self::PART, $parts[1]);
        self::assertSame(409, $this->sendPart($bob, $id, 2 * self::PART, $parts[0])->status, 'More than the size of the file');
        $this->sendPart($bob, $id, 2 * self::PART, $parts[2]);

        $first = $this->step($bob, 'finish', ['id' => $id]);
        $second = $this->step($bob, 'finish', ['id' => $id]);
        self::assertSame(hash('sha256', $content), $first->json('hash'));
        self::assertSame($first->json('file_id'), $second->json('file_id'));
        self::assertSame(1, $this->countFiles());
    }

    /**
     * The browser asks again if the server needs long, so several requests can finish a file
     */
    public function testParallelRequestsCreateOneFile(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            self::markTestSkipped('The test server of PHP only runs one request at a time on Windows');
        }

        $bob = $this->loggedInUser('bob');
        $content = $this->text(1.5);
        $id = $this->start($bob, 'a.txt', strlen($content))->json('id');
        $this->sendPart($bob, $id, 0, substr($content, 0, 100));
        $part = new CURLStringFile(substr($content, 100), 'blob');

        self::assertSame([200, 409, 409, 409], $this->parallel($bob, ['step' => 'send', 'id' => $id, 'offset' => 100, 'part' => $part]));

        $answers = $this->parallel($bob, ['step' => 'finish', 'id' => $id]);
        self::assertContains(200, $answers);
        self::assertSame([], array_diff($answers, [200, 202]));
        self::assertSame(hash('sha256', $content), $this->step($bob, 'finish', ['id' => $id])->json('hash'));
        self::assertSame(1, $this->countFiles());
        self::assertCount(1, $this->filesOnDisk('bob'));
    }

    /**
     * Send a request four times at once and return the sorted statuses
     */
    private function parallel(Browser $browser, array $fields): array
    {
        $multi = curl_multi_init();
        $requests = [];

        for ($i = 0; $i < 4; $i++) {
            $requests[$i] = curl_init("{$this->app->url}/actions/upload_part.php");
            curl_setopt_array($requests[$i], [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_COOKIE => 'PHPSESSID=' . $browser->cookie('PHPSESSID'),
                CURLOPT_POSTFIELDS => ['csrf' => $this->tokens[$browser]] + $fields,
            ]);
            curl_multi_add_handle($multi, $requests[$i]);
        }

        do {
            curl_multi_exec($multi, $running);
            curl_multi_select($multi);
        } while ($running);

        $statuses = array_map(fn($request) => curl_getinfo($request, CURLINFO_RESPONSE_CODE), $requests);
        sort($statuses);

        return $statuses;
    }

    public function testUploadGoesOnAfterANewLogin(): void
    {
        $content = $this->text(2);
        $bob = $this->loggedInUser('bob');
        $id = $this->start($bob, 'a.txt', strlen($content))->json('id');
        $this->sendPart($bob, $id, 0, substr($content, 0, self::PART));

        $bob = $this->loggedIn('bob');
        $resumed = $this->start($bob, 'a.txt', strlen($content), $id);
        self::assertSame([$id, self::PART], [$resumed->json('id'), $resumed->json('offset')]);

        // Another file does not continue it
        self::assertNotSame($id, $this->start($bob, 'b.txt', strlen($content), $id)->json('id'));
        self::assertNotSame($id, $this->start($bob, 'a.txt', strlen($content) - 1, $id)->json('id'));

        $this->sendPart($bob, $id, self::PART, substr($content, self::PART));
        self::assertSame(hash('sha256', $content), $this->step($bob, 'finish', ['id' => $id])->json('hash'));
    }

    public function testUploadsOfOthersCannotBeUsed(): void
    {
        $content = $this->text(1);
        $id = $this->sendAll($this->loggedInUser('bob'), 'a.txt', $content);
        $eve = $this->loggedInUser('eve');

        self::assertNotSame($id, $this->start($eve, 'a.txt', strlen($content), $id)->json('id'));

        foreach (['finish', 'cancel'] as $step) {
            self::assertSame(404, $this->step($eve, $step, ['id' => $id])->status);
        }

        self::assertSame(404, $this->sendPart($eve, $id, 0, 'x')->status);

        foreach (['../settings/x', '', str_repeat('a', 32), "{$id}/../x"] as $wrong) {
            self::assertSame(404, $this->step($eve, 'finish', ['id' => $wrong])->status);
        }

        self::assertContains("{$id}.part", $this->partialFiles());
        self::assertSame(404, $this->guest()->get("uploads/partial/{$id}.part")->status, 'It has no direct link');
    }

    public function testRulesAreCheckedAtTheStartAndAtTheEnd(): void
    {
        $this->app->query("UPDATE roles SET size_limit = '3 MB' WHERE id = 1");
        $bob = $this->loggedInUser('bob');
        $error = fn(string $name, int $size) => $this->start($bob, $name, $size)->json('error');

        self::assertSame('File is too large', $error('a.txt', 3 * self::PART + 1));
        self::assertSame('File type is not allowed', $error('a.php', 10));
        self::assertSame('File type is not allowed', $error(str_repeat('a', 252) . '.txt', 10));
        self::assertNotEmpty($error('a.txt', 0));
        self::assertNotEmpty($error('a.txt', -1));
        self::assertSame(0, $this->countPartial());

        $id = $this->sendAll($bob, 'shell.txt', '<?php echo 1; ' . $this->text(1.2));
        self::assertSame(400, $this->step($bob, 'finish', ['id' => $id])->status);
        self::assertSame([0, 0, []], [$this->countPartial(), $this->countFiles(), $this->partialFiles()], 'It is deleted');
        self::assertSame([], $this->filesOnDisk('bob'));

        $content = $this->text(1.3);
        $this->app->query('INSERT INTO blocked_files (hash, filename, created_at) VALUES (?, ?, NOW())', [hash('sha256', $content), 'x']);
        $id = $this->sendAll($bob, 'blocked.txt', $content);
        self::assertSame(400, $this->step($bob, 'finish', ['id' => $id])->status);
        self::assertSame(0, $this->countFiles());
    }

    public function testRunningUploadsReserveTheirSpace(): void
    {
        $this->app->query("UPDATE roles SET storage_limit = '5 MB' WHERE id = 1");
        $bob = $this->loggedInUser('bob');
        $first = $this->start($bob, 'a.txt', 3 * self::PART)->json('id');

        self::assertStringContainsString('storage', $this->start($bob, 'b.txt', 3 * self::PART)->json('error'));
        self::assertSame(200, $this->start($this->loggedInUser('eve'), 'b.txt', 3 * self::PART)->status);

        $this->step($bob, 'cancel', ['id' => $first]);
        $second = $this->start($bob, 'b.txt', 3 * self::PART);
        self::assertSame(200, $second->status);

        // An upload that stopped gives its space to another one
        $this->app->query('UPDATE partial_uploads SET updated_at = updated_at - 700');
        self::assertSame(200, $this->start($bob, 'c.txt', 3 * self::PART)->status);
        self::assertSame(404, $this->sendPart($bob, $second->json('id'), 0, 'x')->status);
        self::assertSame(2, $this->countPartial());
    }

    public function testUploadCanBeCanceled(): void
    {
        $bob = $this->loggedInUser('bob');
        $id = $this->sendAll($bob, 'a.txt', $this->text(1));
        self::assertSame(200, $this->step($bob, 'cancel', ['id' => $id])->status);
        self::assertSame([0, []], [$this->countPartial(), glob($this->app->path('uploads/partial/*'))]);
    }

    public function testUserCannotCreateEndlessUploads(): void
    {
        $bob = $this->loggedInUser('bob');

        for ($i = 0; $i < 52; $i++) {
            self::assertSame(200, $this->start($bob, "{$i}.txt", 100)->status);
        }

        self::assertSame(50, $this->countPartial());
        self::assertCount(50, $this->partialFiles());
    }

    public function testOldUploadsAreDeleted(): void
    {
        $bob = $this->loggedInUser('bob');
        $old = $this->start($bob, 'old.txt', 100)->json('id');
        $new = $this->start($bob, 'new.txt', 100)->json('id');
        $this->app->query('UPDATE partial_uploads SET updated_at = updated_at - 90000 WHERE id = ?', [$old]);
        file_put_contents($this->app->path('uploads/partial/lost.part'), 'x');
        touch($this->app->path('uploads/partial/lost.part'), time() - 90000);

        $this->app->query("UPDATE settings SET setting_value = '0' WHERE setting_key = 'last_cleanup'");
        $this->guest()->get('login.php');
        $this->guest()->get('login.php');

        self::assertSame(["{$new}.part"], $this->partialFiles());
        self::assertSame(1, $this->countPartial());
    }

    public function testGuestsNeedPublicUploads(): void
    {
        self::assertSame('login.php', $this->guest()->post('actions/upload_part.php', ['step' => 'start'])->location);
        $this->setting('public_upload', '1');
        $guest = $this->guest();
        $content = $this->text(1.1);
        $response = $this->step($guest, 'finish', ['id' => $this->sendAll($guest, 'a.txt', $content)]);

        self::assertSame(hash('sha256', $content), $response->json('hash'));
        self::assertNull($response->json('storage'), 'Guests do not see the used storage');
        self::assertSame(413, $this->sendPart($guest, 'x', 0, $this->text(2.5))->status, 'The browser tries smaller parts');
    }

    public function testUploadPageWorksWithoutTheTable(): void
    {
        $bob = $this->loggedInUser('bob');
        self::assertStringContainsString('data-part-url=', $bob->get('index.php')->body);

        $this->app->query("UPDATE settings SET setting_value = '16' WHERE setting_key = 'db_version'");
        $this->app->query("INSERT INTO settings (setting_key, setting_value) VALUES ('db_upgrade_failed', ?)", [time()]);

        try {
            $page = $bob->get('index.php')->body;
            self::assertStringNotContainsString('data-part-url=', $page);
            self::assertStringContainsString('Up to 2 MB per file', $page);
            self::assertSame(200, $bob->upload()->status);
        } finally {
            $this->app->query("DELETE FROM settings WHERE setting_key = 'db_upgrade_failed'");
            $this->guest()->get('login.php');
        }
    }

    private function sessionFile(string $id): string
    {
        return dirname(rtrim($this->app->path(''), '/')) . "/sessions/sess_{$id}";
    }

    /**
     * The id of the session changes every 5 minutes, also while files are uploaded
     */
    public function testNewSessionIdDoesNotLogTheUserOut(): void
    {
        $bob = $this->loggedInUser('bob');
        $bob->get('index.php');
        $old = $bob->cookie('PHPSESSID');
        $path = $this->sessionFile($old);
        file_put_contents($path, preg_replace('/last_token_refresh\|i:\d+/', 'last_token_refresh|i:1000000000', file_get_contents($path)));

        self::assertSame(200, $bob->get('index.php')->status);
        $new = $bob->cookie('PHPSESSID');
        self::assertNotSame($old, $new);

        // A part that was already on its way
        $late = $this->guest();
        $late->setCookie('PHPSESSID', $old);
        self::assertSame(200, $this->start($late, 'a.txt', 100)->status);
        self::assertSame($old, $late->cookie('PHPSESSID'), 'The answer must not replace the new cookie');
        self::assertSame(200, $bob->get('profile/my_files.php')->status);
        self::assertSame($new, $bob->cookie('PHPSESSID'));

        // It only works for a short time
        file_put_contents($path, preg_replace('/replaced_at\|i:\d+/', 'replaced_at|i:1000000000', file_get_contents($path)));
        self::assertSame('login.php', $late->get('profile/my_files.php')->location);
        self::assertSame(200, $bob->get('profile/my_files.php')->status);
    }

    public function testReplacedSessionEndsWithANewPassword(): void
    {
        $bob = $this->loggedInUser('bob');
        $bob->get('index.php');
        $old = $bob->cookie('PHPSESSID');
        $path = $this->sessionFile($old);
        file_put_contents($path, preg_replace('/last_token_refresh\|i:\d+/', 'last_token_refresh|i:1000000000', file_get_contents($path)));
        $bob->get('index.php');

        $bob->submit('profile/actions/update.php', [
            'id' => $this->user('bob', 'id'), 'username' => 'bob', 'email' => 'bob@example.com', 'password' => 'New-Passw0rd', 'current_password' => App::PASSWORD,
        ], 'profile/account.php');
        $thief = $this->guest();
        $thief->setCookie('PHPSESSID', $old);

        self::assertSame('logout.php', $thief->get('profile/my_files.php')->location);
        self::assertSame(200, $bob->get('profile/my_files.php')->status);
    }
}
