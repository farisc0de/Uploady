<?php

namespace Uploady\Tests;

use Uploady\Tests\Support\Browser;
use Uploady\Tests\Support\Response;
use Uploady\Tests\Support\TestCase;

/**
 * Every action is found automatically, so new ones are tested too
 */
final class RequestGuardTest extends TestCase
{
    private const GUEST_ACTIONS = ['actions/delete_file.php', 'actions/reportabuse.php', 'actions/update_file.php', 'actions/upload_file.php', 'actions/upload_part.php', 'actions/upload_request.php'];
    private const NEW_ACTIONS = ['actions/new_test.php', 'profile/actions/new_test.php', 'admin/users/actions/new_test.php'];

    protected function tearDown(): void
    {
        foreach (self::NEW_ACTIONS as $action) {
            @unlink($this->app->path($action));
        }

        parent::tearDown();
    }

    private function actions(): array
    {
        $actions = array_merge(...array_map(
            fn($folder) => glob($this->app->path("{$folder}/*.php")),
            ['actions', 'profile/actions', 'admin/*/actions']
        ));
        $root = str_replace('\\', '/', $this->app->path(''));

        return array_map(fn($path) => ltrim(substr(str_replace('\\', '/', $path), strlen(rtrim($root, '/'))), '/'), $actions);
    }

    private function isRefused(Response $response): bool
    {
        return $response->status === 403 || str_contains($response->location, 'msg=csrf');
    }

    private function snapshot(): array
    {
        return array_map(
            fn($table) => $this->app->query("SELECT * FROM {$table} ORDER BY id"),
            ['users', 'files', 'settings', 'pages', 'pages_translation', 'languages', 'roles', 'comments', 'reports']
        );
    }

    public function testAllActionsAreFound(): void
    {
        self::assertGreaterThanOrEqual(32, count($this->actions()));
        self::assertContains('admin/users/actions/delete.php', $this->actions());

        foreach ($this->actions() as $action) {
            $code = file_get_contents($this->app->path($action));
            self::assertMatchesRegularExpression('#(\.\./)+session\.php#', $code, "{$action} is not protected");
        }
    }

    public function testActionsNeedATokenAndAPostRequest(): void
    {
        $id = $this->loggedInUser('bob')->upload()->json('file_id');
        $fields = [
            'csrf' => str_repeat('0', 64), 'id' => $this->user('bob', 'id'), 'userid' => [$this->user('bob', 'id')], 'file_id' => $id, 'fileid' => [$id],
            'lang' => 'it', 'status' => 'inactive', 'username' => 'x', 'email' => 'x@example.com', 'password' => 'x', 'slug' => ['about'],
            'text' => 'x', 'tags' => 'x', 'action' => 'delete', 'website_name' => 'x', 'button' => 'css', 'editor' => 'x',
        ];
        $admin = $this->admin();
        $before = $this->snapshot();

        foreach ($this->actions() as $action) {
            self::assertTrue($this->isRefused($admin->post($action, $fields)), "{$action} with a wrong token");
            self::assertTrue($this->isRefused($admin->post($action, array_diff_key($fields, ['csrf' => 1]))), "{$action} without a token");

            $get = $admin->get($action . '?' . http_build_query(['csrf' => $admin->token('index.php')] + $fields));
            self::assertContains($get->status, [302, 405], "{$action} with GET");
            self::assertStringNotContainsString('msg=', $get->location, "{$action} with GET");
        }

        self::assertEquals($before, $this->snapshot());
        self::assertSame([], glob($this->app->path('uploads/settings/custom.*')));
    }

    public function testGuestsCanOnlyUseTheirActions(): void
    {
        $this->setting('public_upload', '1');
        $guest = $this->guest();
        $token = $guest->token('index.php');

        foreach ($this->actions() as $action) {
            $response = $guest->post($action, ['csrf' => $token]);

            in_array($action, self::GUEST_ACTIONS, true)
                ? self::assertNotSame('login.php', $response->location, $action)
                : self::assertSame('login.php', $response->location, $action);
        }
    }

    public function testUsersCannotUseTheActionsOfAdmins(): void
    {
        $bob = $this->loggedInUser('bob');
        $token = $bob->token('index.php');

        foreach (preg_grep('#^admin/#', $this->actions()) as $action) {
            self::assertSame('index.php', $bob->post($action, ['csrf' => $token])->location, $action);
        }
    }

    /**
     * A new action is protected without any code in it
     */
    public function testNewActionIsClosedByDefault(): void
    {
        $this->setting('public_upload', '1');
        $bob = $this->loggedInUser('bob');
        $admin = $this->admin();
        $send = fn(Browser $browser, string $action, bool $has_token = true) => $browser->post($action, $has_token ? ['csrf' => $browser->token('index.php')] : [])->body;

        foreach (self::NEW_ACTIONS as $action) {
            $depth = str_repeat('../', substr_count(dirname($action), '/') + (str_starts_with($action, 'admin/') ? 0 : 1));
            file_put_contents($this->app->path($action), "<?php include_once '{$depth}session.php'; echo 'It ran';");

            self::assertSame('', $send($this->guest(), $action), $action);
            self::assertSame('', $send($admin, $action, false), $action);
            self::assertSame('It ran', $send($admin, $action), $action);
            self::assertSame(str_starts_with($action, 'admin/') ? '' : 'It ran', $send($bob, $action), $action);
        }
    }

    public function testPagesWithoutAFormRefusePostRequests(): void
    {
        $bob = $this->loggedInUser('bob');

        foreach (['index.php', 'profile/account.php', 'profile/my_files.php', 'supported.php'] as $page) {
            self::assertSame(405, $bob->post($page, ['csrf' => $bob->token('index.php')])->status, $page);
        }

        self::assertSame(405, $this->admin()->post('admin/users/view.php', ['x' => 1])->status);
    }

    /**
     * Scripts get JSON, but a form of the browser goes back to its page
     */
    public function testErrorsFitTheRequest(): void
    {
        $bob = $this->loggedInUser('bob');
        $id = $bob->upload()->json('file_id');
        $navigate = ['Sec-Fetch-Mode: navigate'];

        self::assertNotEmpty($bob->post('actions/update_file.php?action=tags', ['file_id' => $id])->json('error'));
        $page = $bob->post('actions/update_file.php?action=tags', ['file_id' => $id], $navigate)->location;
        self::assertStringContainsString("edit.php?file_id={$id}&msg=csrf_error", $page);
        self::assertStringContainsString('alert-danger', $bob->get($page)->body);

        self::assertStringContainsString('download.php?file_id=a%26b%23&msg=csrf_error#comments', $bob->post('actions/comment.php', ['file_id' => 'a&b#'])->location);
        self::assertStringContainsString('reportabuse.php?file_id=&msg=csrf', $bob->post('actions/reportabuse.php', ['fileid' => ['x']])->location);
    }
}
