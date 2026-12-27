<?php

namespace Uploady\Tests;

use CURLStringFile;
use Uploady\Tests\Support\Browser;
use Uploady\Tests\Support\Response;
use Uploady\Tests\Support\TestCase;

/**
 * Links that let people without an account send files to a user
 */
final class UploadRequestsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->guest()->get('login.php');
        $this->app->query('DELETE FROM upload_requests');
        $this->app->query('DELETE FROM partial_uploads');
    }

    protected function tearDown(): void
    {
        $this->app->query("UPDATE settings SET setting_value = '1' WHERE setting_key = 'requests_status'");
        $this->app->query("UPDATE roles SET storage_limit = '', max_days = 0, size_limit = '150 MB' WHERE id = 1");

        parent::tearDown();
    }

    private function save(Browser $browser, array $fields = []): Response
    {
        return $browser->submit('profile/actions/request.php', $fields + ['title' => 'Send your documents', 'message' => '', 'until' => '', 'max_files' => '', 'password' => ''], 'profile/request.php');
    }

    /**
     * Create a request and return its code
     */
    private function create(Browser $browser, array $fields = []): string
    {
        self::assertStringContainsString('msg=request_saved', $this->save($browser, $fields)->location);

        return $this->app->value('SELECT code FROM upload_requests ORDER BY id DESC LIMIT 1');
    }

    private function step(Browser $browser, string $code, string $step, array $fields = []): Response
    {
        return $browser->post('actions/upload_request.php', ['csrf' => $browser->token('login.php'), 'request' => $code, 'step' => $step] + $fields);
    }

    /**
     * Send a file like the page does
     */
    private function sendFile(Browser $browser, string $code, string $name = 'a.txt', string $content = 'content', string $sender = ''): Response
    {
        $start = $this->step($browser, $code, 'start', ['name' => $name, 'size' => strlen($content)]);

        if ($start->status !== 200) {
            return $start;
        }

        $id = $start->json('id');
        self::assertSame(200, $this->step($browser, $code, 'send', ['id' => $id, 'offset' => 0, 'part' => new CURLStringFile($content, 'blob')])->status);

        return $this->step($browser, $code, 'finish', ['id' => $id, 'sender' => $sender]);
    }

    private function received(): int
    {
        return (int) $this->app->value('SELECT received FROM upload_requests ORDER BY id DESC LIMIT 1');
    }

    public function testStrangerSendsAFile(): void
    {
        $this->app->query('UPDATE roles SET max_days = 9 WHERE id = 1');
        $bob = $this->loggedInUser('bob');
        $code = $this->create($bob, ['message' => "Line 1\nLine 2 <b>x</b>", 'max_files' => '3']);
        self::assertStringContainsString("/?r={$code}", $bob->get('profile/requests.php')->body);

        // Public uploads are off, but the link works
        $guest = $this->guest();
        self::assertSame("request.php?r={$code}", $guest->get("?r={$code}")->location);
        $page = $guest->get("request.php?r={$code}");
        self::assertSame(200, $page->status);
        self::assertStringContainsString('Send your documents', $page->body);
        self::assertStringContainsString("Line 2 &lt;b&gt;x&lt;/b&gt;", $page->body);
        self::assertStringContainsString('Files left: 3', $page->body);
        self::assertStringNotContainsString($this->user('bob', 'email'), $page->body);
        self::assertStringNotContainsString($this->user('bob', 'user_id'), $page->body);

        $response = $this->sendFile($guest, $code, 'cv.txt', 'my cv', '  Anna <i> ');
        self::assertSame(['filename' => 'cv.txt', 'filesize' => '5.00 B'], json_decode($response->body, true), 'No links or ids');

        self::assertSame(1, $this->countFiles('bob'));
        self::assertSame(9, json_decode($this->app->value('SELECT file_settings FROM files'), true)['delete_at']['days']);
        self::assertSame(1, $this->received());
        $list = $bob->get('profile/my_files.php')->body;
        self::assertStringContainsString('From <bdi>Anna &lt;i&gt;</bdi>', $list);
        self::assertStringContainsString('cv.txt', $list);
        self::assertSame('login.php', $guest->get('index.php')->location, 'The guest can still not upload elsewhere');
    }

    public function testReceivedFilesCanBeFiltered(): void
    {
        $bob = $this->loggedInUser('bob');
        $bob->upload('own.txt', 'own');
        $first = $this->create($bob, ['title' => 'First']);
        $this->sendFile($this->guest(), $first, 'one.txt', 'file 1');
        $second = $this->create($bob, ['title' => 'Second']);
        $this->sendFile($this->guest(), $second, 'two.txt', 'file 2');
        $id = $this->app->value('SELECT id FROM upload_requests WHERE code = ?', [$first]);

        $page = $bob->get("profile/my_files.php?request={$id}")->body;
        self::assertStringContainsString('one.txt', $page);
        self::assertStringNotContainsString('two.txt', $page);
        self::assertStringNotContainsString('own.txt', $page);
        self::assertStringContainsString('Files for <bdi>First</bdi>', $page);

        // The id of somebody else does not filter or show its title
        $eve = $this->loggedInUser('eve');
        self::assertStringNotContainsString('First', $eve->get("profile/my_files.php?request={$id}")->body);
    }

    public function testClosedLinksLookTheSame(): void
    {
        $bob = $this->loggedInUser('bob');
        $code = $this->create($bob, ['max_files' => '1']);
        $guest = $this->guest();
        $missing = $guest->get('request.php?r=aaaaaaaaaa');
        self::assertSame(404, $missing->status);
        self::assertStringContainsString('This link is not available', $missing->body);

        $changes = [
            'closed' => ['is_open = 0', 'is_open = 1'],
            'expired' => ['expires_at = 1000', 'expires_at = NULL'],
            'full' => ['received = 1', 'received = 0'],
        ];

        foreach ($changes as $name => [$change, $back]) {
            $this->app->query("UPDATE upload_requests SET {$change}");
            $page = $guest->get("request.php?r={$code}");
            self::assertSame(404, $page->status, $name);
            self::assertStringNotContainsString('Send your documents', $page->body, $name);
            self::assertSame(400, $this->sendFile($guest, $code)->status, $name);
            $this->app->query("UPDATE upload_requests SET {$back}");
        }

        $this->app->query("UPDATE users SET is_active = 0 WHERE username = 'bob'");
        self::assertSame(400, $this->sendFile($guest, $code)->status, 'The user is deactivated');
        $this->app->query("UPDATE users SET is_active = 1 WHERE username = 'bob'");

        $this->app->query("UPDATE settings SET setting_value = '0' WHERE setting_key = 'requests_status'");
        self::assertSame(404, $guest->get("request.php?r={$code}")->status, 'Turned off by the admin');
        self::assertSame(400, $this->sendFile($guest, $code)->status);
        self::assertSame('profile/my_files.php', $bob->get('profile/requests.php')->location);
        self::assertSame(0, $this->countFiles());

        foreach (['', 'x', "' OR 1=1", 'aaaaaaaaaaa'] as $wrong) {
            self::assertSame(404, $guest->get('request.php?r=' . urlencode($wrong))->status);
        }

        self::assertSame(404, $guest->get('request.php?r[]=x')->status);
    }

    public function testNumberOfFilesIsLimited(): void
    {
        $code = $this->create($this->loggedInUser('bob'), ['max_files' => '2']);
        $guest = $this->guest();

        self::assertSame(200, $this->sendFile($guest, $code, '1.txt', 'file 1')->status);
        self::assertSame(400, $this->sendFile($guest, $code, 'bad.txt', '<?php echo 1;')->status);
        self::assertSame(1, $this->received(), 'A rejected file does not count');

        // A running upload takes the last place
        $running = $this->step($guest, $code, 'start', ['name' => '2.txt', 'size' => 5])->json('id');
        self::assertNotEmpty($running);
        self::assertStringContainsString('does not accept more files', $this->sendFile($guest, $code, '3.txt', 'file 3')->json('error'));
        $this->step($guest, $code, 'cancel', ['id' => $running]);
        self::assertSame(200, $this->sendFile($guest, $code, '2.txt', 'file 2')->status);
        self::assertSame(404, $guest->get("request.php?r={$code}")->status);
        self::assertSame(2, $this->countFiles());

        // Deleting a file does not open the link again
        $this->app->query('DELETE FROM files');
        self::assertSame(400, $this->sendFile($guest, $code)->status);
    }

    public function testPasswordProtectsTheLink(): void
    {
        $code = $this->create($this->loggedInUser('bob'), ['password' => 'secret123', 'message' => 'Hidden message']);
        $guest = $this->guest();
        $unlock = fn(Browser $browser, string $password) => $browser->submit("request.php?r={$code}", ['password' => $password], 'login.php');

        $page = $guest->get("request.php?r={$code}")->body;
        self::assertStringNotContainsString('Send your documents', $page);
        self::assertStringNotContainsString('Hidden message', $page);
        self::assertSame(400, $this->sendFile($guest, $code)->status);
        self::assertStringContainsString('The password is wrong', $unlock($guest, 'wrong')->body);
        self::assertSame("request.php?r={$code}", $unlock($guest, 'secret123')->location);
        self::assertStringContainsString('Hidden message', $guest->get("request.php?r={$code}")->body);
        self::assertSame(200, $this->sendFile($guest, $code)->status);
        self::assertSame(400, $this->sendFile($this->guest(), $code)->status, 'Every visitor needs it');

        $thief = $this->guest();

        for ($i = 0; $i < 10; $i++) {
            $unlock($thief, "wrong{$i}");
        }

        self::assertStringContainsString('Too many', $unlock($thief, 'secret123')->body);
        self::assertStringNotContainsString('secret123', json_encode($this->app->query('SELECT * FROM upload_requests')));
    }

    public function testOwnerChangesTheRequest(): void
    {
        $bob = $this->loggedInUser('bob');
        $code = $this->create($bob, ['password' => 'secret123', 'until' => date('Y-m-d', time() + 86400 * 3), 'max_files' => '5']);
        $id = (int) $this->app->value('SELECT id FROM upload_requests');
        $row = fn() => $this->app->query('SELECT * FROM upload_requests')[0];
        $password = $row()['password'];
        self::assertSame(gmdate('Y-m-d', time() + 86400 * 3) . ' 23:59:59', gmdate('Y-m-d H:i:s', $row()['expires_at']));

        $this->save($bob, ['id' => $id, 'title' => 'New <title>', 'until' => '', 'max_files' => '']);
        self::assertSame(['New <title>', null, 0, $code, $password], [$row()['title'], $row()['expires_at'], (int) $row()['max_files'], $row()['code'], $row()['password']]);
        self::assertStringContainsString('New &lt;title&gt;', $bob->get('profile/requests.php')->body);
        $this->save($bob, ['id' => $id, 'remove_password' => 1]);
        self::assertNull($row()['password']);

        foreach (['close' => 0, 'open' => 1] as $button => $is_open) {
            $bob->submit('profile/actions/request.php', [$button => $id], 'index.php');
            self::assertSame($is_open, (int) $row()['is_open']);
        }

        $guest = $this->guest();
        $this->sendFile($guest, $code);
        $running = $this->step($guest, $code, 'start', ['name' => '2.txt', 'size' => 5])->json('id');
        $bob->submit('profile/actions/request.php', ['delete' => $id], 'index.php');
        self::assertSame([], $this->app->query('SELECT id FROM upload_requests'));
        self::assertSame(400, $this->step($guest, $code, 'finish', ['id' => $running])->status);
        self::assertSame([1, 0], [$this->countFiles('bob'), (int) $this->app->value('SELECT COUNT(*) FROM partial_uploads WHERE file_id IS NULL')]);
        self::assertSame(200, $bob->get('profile/my_files.php')->status);
    }

    public function testOthersCannotChangeTheRequest(): void
    {
        $this->create($this->loggedInUser('bob'));
        $before = $this->app->query('SELECT * FROM upload_requests');
        $eve = $this->loggedInUser('eve');
        $id = $before[0]['id'];

        self::assertStringNotContainsString('Send your documents', $eve->get('profile/requests.php')->body);
        self::assertSame('profile/requests.php', $eve->get("profile/request.php?id={$id}")->location);
        $this->save($eve, ['id' => $id, 'title' => 'Hacked']);

        foreach (['close', 'delete'] as $button) {
            $eve->submit('profile/actions/request.php', [$button => $id], 'index.php');
        }

        self::assertSame($before, $this->app->query('SELECT * FROM upload_requests'));
        self::assertSame('login.php', $this->guest()->get('profile/requests.php')->location);
    }

    public function testInvalidFormsAreRejected(): void
    {
        $bob = $this->loggedInUser('bob');
        $forms = [
            ['title' => ''], ['title' => ' '], ['title' => str_repeat('a', 101)], ['until' => '2020-01-01'], ['until' => '2030-02-31'], ['until' => 'x'],
            ['max_files' => '-1'], ['max_files' => '1.5'], ['max_files' => '100000'],
        ];

        foreach ($forms as $i => $fields) {
            self::assertStringContainsString('msg=request_invalid', $this->save($bob, $fields)->location, (string) $i);
        }

        self::assertStringContainsString('msg=password_length', $this->save($bob, ['password' => '12345', 'message' => 'Still here'])->location);
        self::assertStringContainsString('Still here', $bob->get('profile/request.php')->body);
        self::assertSame([], $this->app->query('SELECT id FROM upload_requests'));

        for ($i = 0; $i < 30; $i++) {
            $this->save($bob);
        }

        self::assertStringContainsString('msg=request_too_many', $this->save($bob)->location);
    }

    public function testLimitsOfTheOwnerAreUsedButNotShown(): void
    {
        $this->app->query("UPDATE roles SET storage_limit = '10 KB', size_limit = '8 KB' WHERE id = 1");
        $code = $this->create($this->loggedInUser('bob'));
        $guest = $this->guest();

        self::assertSame('File is too large', $this->sendFile($guest, $code, 'a.txt', str_repeat('a', 9000))->json('error'));
        self::assertSame('File type is not allowed', $this->sendFile($guest, $code, 'a.php')->json('error'));
        self::assertSame(200, $this->sendFile($guest, $code, 'a.txt', str_repeat("Some text\n", 700))->status);
        $error = $this->sendFile($guest, $code, 'b.txt', str_repeat("Other text\n", 700))->json('error');
        self::assertStringContainsString('not enough space', $error);
        self::assertDoesNotMatchRegularExpression('/\d/', $error, 'It does not show the free space');
    }

    /**
     * The link must not give access to anything else
     */
    public function testLinkOnlyWorksForItsOwnUploads(): void
    {
        $bob = $this->loggedInUser('bob');
        $first = $this->create($bob);
        $second = $this->create($bob);
        $token = $bob->token('index.php');
        $own = $bob->post('actions/upload_part.php', ['csrf' => $token, 'step' => 'start', 'name' => 'own.txt', 'size' => 5])->json('id');
        $guest = $this->guest();
        $sent = $this->step($guest, $first, 'start', ['name' => 'a.txt', 'size' => 5])->json('id');

        foreach (['finish', 'cancel'] as $step) {
            self::assertSame(404, $this->step($guest, $first, $step, ['id' => $own])->status, 'An upload of the owner');
            self::assertSame(404, $this->step($guest, $second, $step, ['id' => $sent])->status, 'Another link');
            self::assertSame(404, $bob->post('actions/upload_part.php', ['csrf' => $token, 'step' => $step, 'id' => $sent])->status);
        }

        self::assertSame(2, (int) $this->app->value('SELECT COUNT(*) FROM partial_uploads'));
    }

    public function testRequestsAreDeletedWithTheAccount(): void
    {
        $this->create($this->loggedInUser('bob'));
        $this->create($this->loggedInUser('eve'));
        $this->admin()->submit('admin/users/actions/delete.php', ['userid' => [$this->user('bob', 'id')]], 'admin/users/view.php');

        self::assertSame([$this->user('eve', 'id')], array_column($this->app->query('SELECT user_id FROM upload_requests'), 'user_id'));
    }
}
