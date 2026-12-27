<?php

namespace Uploady\Tests;

use Uploady\Tests\Support\Browser;
use Uploady\Tests\Support\Response;
use Uploady\Tests\Support\TestCase;

/**
 * Preview, versions and the code for the page head
 */
final class CustomCodeTest extends TestCase
{
    private const PAGE = 'admin/custom/view.php';

    protected function setUp(): void
    {
        parent::setUp();

        $this->guest()->get('login.php');
        $this->app->query('DELETE FROM custom_code');
    }

    protected function tearDown(): void
    {
        $this->app->query('DELETE FROM custom_code');
        array_map('unlink', glob($this->app->path('uploads/settings/custom.*')));

        parent::tearDown();
    }

    private function publish(Browser $admin, string $type, string $code): string
    {
        return $admin->submit('admin/custom/actions/save.php', ['button' => $type, 'editor' => $code], self::PAGE)->body;
    }

    private function preview(Browser $admin, array $codes): Response
    {
        return $admin->submit('admin/custom/actions/preview.php', ['code' => $codes], self::PAGE);
    }

    private function versions(string $type): array
    {
        return array_column($this->app->query('SELECT code FROM custom_code WHERE type = ? AND is_draft = 0 ORDER BY id DESC', [$type]), 'code');
    }

    public function testHeadCodeIsNotUsedOnPagesWithPasswords(): void
    {
        $code = '<meta name="google-site-verification" content="x&y"><script>banner("</div>")</script>';
        $bob = $this->loggedInUser('bob');
        $guest = $this->guest();
        self::assertSame('success', $this->publish($this->admin(), 'head', $code));

        foreach ([[$guest, 'supported.php'], [$bob, 'index.php'], [$bob, 'profile/my_files.php']] as [$browser, $page]) {
            $body = $browser->get($page)->body;
            self::assertStringContainsString($code, strstr($body, '</head>', true), $page);
            self::assertSame(1, substr_count($body, $code));
        }

        foreach ([[$guest, 'login.php'], [$guest, 'signup.php'], [$guest, 'forgot-password.php'], [$bob, 'profile/account.php'], [$bob, 'profile/auth.php'], [$bob, 'profile/request.php']] as [$browser, $page]) {
            $response = $browser->get($page);
            self::assertSame(200, $response->status, $page);
            self::assertStringNotContainsString('banner(', $response->body, $page);
            self::assertDoesNotMatchRegularExpression('/<!-- [0-9a-f]{32} -->/', $response->body, 'The marker is removed');
            self::assertStringContainsString('</html>', $response->body);
        }

        self::assertStringNotContainsString('banner(', $this->guest()->get('supported.php?safe=1')->body, 'Safe mode');
        self::assertStringNotContainsString('banner("', $this->admin()->get('admin/index.php')->body);
        self::assertStringStartsWith('text/plain', $this->contentType('uploads/settings/custom.head.txt'), 'It is not a page');
    }

    private function contentType(string $path): string
    {
        foreach ($this->guest()->headers($path) as $line) {
            if (stripos($line, 'Content-Type:') === 0) {
                return trim(substr($line, 13));
            }
        }

        return '';
    }

    public function testPreviewIsOnlyForTheAdmin(): void
    {
        $admin = $this->admin();
        $this->publish($admin, 'css', 'body { color: red; }');
        self::assertSame('index.php', $this->preview($admin, ['css' => "body {\r\n  color: blue; }", 'js' => 'draftScript()', 'head' => '<meta name="draft">'])->location);

        $page = $admin->get('index.php')->body;
        self::assertStringContainsString('Preview: only you see this code', $page);
        self::assertStringContainsString('<meta name="draft">', $page);
        self::assertStringContainsString('admin/custom/code.php?preview=css', $page);
        self::assertSame("body {\n  color: blue; }", $admin->get('admin/custom/code.php?preview=css')->body);
        self::assertSame('draftScript()', $admin->get('admin/custom/code.php?preview=js')->body);

        $bob = $this->loggedInUser('bob');

        foreach ([$this->guest(), $bob, $this->admin()] as $browser) {
            $page = $browser->get('supported.php')->body;
            self::assertStringNotContainsString('name="draft"', $page);
            self::assertStringNotContainsString('code.php', $page);
        }

        self::assertSame('index.php', $bob->get('admin/custom/code.php?preview=css')->location);
        self::assertSame('login.php', $this->guest()->get('admin/custom/code.php?preview=js')->location);
        self::assertSame('body { color: red; }', file_get_contents($this->app->path('uploads/settings/custom.css')));
        self::assertSame([], glob($this->app->path('uploads/settings/custom.js')), 'Drafts are not in a public folder');

        // The preview has no scripts on pages with a password either
        self::assertStringNotContainsString('preview=js', $admin->get('profile/account.php')->body);
        self::assertStringContainsString('uploads/settings/custom.css', $admin->get('index.php?preview=0')->body);
        self::assertStringNotContainsString('Preview: only', $admin->get('index.php')->body);
    }

    public function testDraftCanBePublishedOrDiscarded(): void
    {
        $admin = $this->admin();
        $this->preview($admin, ['css' => 'draft one', 'js' => 'draft two', 'head' => '']);
        self::assertSame(2, (int) $this->app->value('SELECT COUNT(*) FROM custom_code WHERE is_draft = 1'), 'Unchanged code is no draft');

        $page = $this->admin()->get(self::PAGE)->body;
        self::assertStringContainsString('draft one', $page, 'Other admins see it too');
        self::assertStringContainsString('Not published yet. Changed by <bdi>admin</bdi>', $page);

        $this->publish($admin, 'css', 'draft one');
        self::assertStringContainsString('msg=draft_deleted', $admin->submit('admin/custom/actions/discard.php', ['type' => 'js'], self::PAGE)->location);
        self::assertStringContainsString('msg=error', $admin->submit('admin/custom/actions/discard.php', ['type' => 'x'], self::PAGE)->location);
        self::assertSame(0, (int) $this->app->value('SELECT COUNT(*) FROM custom_code WHERE is_draft = 1'));
        self::assertStringNotContainsString('draft two', $admin->get(self::PAGE)->body);
    }

    public function testVersionsCanBeRestored(): void
    {
        // The code of an older version of Uploady, or of somebody who changed the file
        file_put_contents($this->app->path('uploads/settings/custom.css'), 'old { }');
        $admin = $this->admin();

        for ($i = 1; $i <= 11; $i++) {
            self::assertSame('success', $this->publish($admin, 'css', "v{$i} { }"));
        }

        $this->publish($admin, 'css', 'v11 { }');
        self::assertSame(array_map(fn($i) => "v{$i} { }", range(11, 2)), $this->versions('css'), 'Ten different versions');
        $this->publish($admin, 'js', 'other()');

        $id = $this->app->value("SELECT id FROM custom_code WHERE code = 'v3 { }'");
        self::assertSame('v3 { }', $admin->get("admin/custom/code.php?version={$id}")->body);
        self::assertStringContainsString('msg=code_published', $admin->submit('admin/custom/actions/restore.php', ['version' => $id], self::PAGE)->location);
        self::assertSame('v3 { }', file_get_contents($this->app->path('uploads/settings/custom.css')));
        self::assertSame(['v3 { }', 'v11 { }'], array_slice($this->versions('css'), 0, 2));
        self::assertSame(['other()'], $this->versions('js'));

        self::assertSame(404, $admin->get('admin/custom/code.php?version=999999')->status);
        self::assertStringContainsString('msg=error', $admin->submit('admin/custom/actions/restore.php', ['version' => 'x'], self::PAGE)->location);
        self::assertSame('custom_code_restored', $this->app->value('SELECT action FROM activity_log ORDER BY id DESC LIMIT 1'));
    }

    public function testFirstVersionKeepsTheOldCode(): void
    {
        file_put_contents($this->app->path('uploads/settings/custom.js'), 'old()');
        $admin = $this->admin();
        $this->publish($admin, 'js', 'new()');
        self::assertSame(['new()', 'old()'], $this->versions('js'));

        file_put_contents($this->app->path('uploads/settings/custom.js'), 'changedOnTheServer()');
        $this->publish($admin, 'js', '');
        self::assertSame(['', 'changedOnTheServer()', 'new()', 'old()'], $this->versions('js'));
        self::assertStringContainsString('Before the first version', $admin->get(self::PAGE)->body);
    }

    public function testCodeIsEscapedAndLimited(): void
    {
        $admin = $this->admin();
        $code = '</div></textarea><script>alert(1)</script>';
        $this->publish($admin, 'css', $code);
        $this->preview($admin, ['css' => $code . '2']);
        self::assertStringNotContainsString('<script>alert(1)', $admin->get(self::PAGE)->body);

        $long = str_repeat('a', 500_001);
        self::assertSame('error', $this->publish($admin, 'css', $long));
        self::assertStringContainsString('msg=code_too_long', $this->preview($admin, ['css' => $long])->location);
        self::assertStringContainsString('msg=code_too_long', $this->preview($admin, ['php' => 'x'])->location);
        self::assertSame($code, file_get_contents($this->app->path('uploads/settings/custom.css')));
        self::assertSame([], glob($this->app->path('uploads/settings/custom.php')));
    }
}
