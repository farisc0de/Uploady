<?php

namespace Uploady\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use Uploady\Tests\Support\TestCase;

final class WebsiteTest extends TestCase
{
    /**
     * The names in My Files
     */
    private function files(\Uploady\Tests\Support\Browser $browser, string $query = ''): array
    {
        $page = $browser->get("profile/my_files.php?{$query}");
        self::assertSame(200, $page->status);
        preg_match_all('#class="cell-title"[^>]*>([^<]*)</a>#', $page->body, $names);

        return array_map(fn($name) => html_entity_decode($name, ENT_QUOTES), $names[1]);
    }

    protected function tearDown(): void
    {
        $this->app->query('DELETE FROM pages_translation');
        $this->app->query('DELETE FROM pages WHERE deletable = 1');

        parent::tearDown();
    }

    private function translate(string $slug, string $title = 'About us', string $language = 'en'): void
    {
        $this->app->query("INSERT INTO pages_translation (page_id, language_id, title, content)
            SELECT p.id, l.id, ?, '<p>Text</p>' FROM pages p, languages l WHERE p.slug = ? AND l.language_code = ?", [$title, $slug, $language]);
    }

    public function testMenuOnlyShowsPagesWithContent(): void
    {
        self::assertStringNotContainsString('page.php', $this->guest()->get('login.php')->body);
        self::assertStringNotContainsString('id="tos"', $this->guest()->get('signup.php')->body, 'There are no terms to agree to');
        self::assertSame(404, $this->guest()->get('page.php?s=terms')->status);

        $this->translate('terms', 'Terms & "rules"');
        $this->translate('about');
        $this->translate('about', 'Arabic title', 'ar');

        $body = $this->guest()->get('signup.php')->body;
        self::assertStringContainsString('page.php?s=about', $body);
        self::assertStringContainsString('Terms &amp; &quot;rules&quot;', $body);
        self::assertStringContainsString('id="tos"', $body);
        self::assertStringNotContainsString('page.php?s=privacy', $body);

        // English is used if a translation is missing
        $arabic = $this->guest()->get('page.php?s=terms&lang=ar');
        self::assertSame(200, $arabic->status);
        self::assertStringContainsString('Arabic title', $arabic->body);
        self::assertStringContainsString('<h1>Terms &amp; &quot;rules&quot;</h1>', $arabic->body);
    }

    public function testNewPageIsCreatedWithItsContent(): void
    {
        $admin = $this->admin();
        $english = $this->app->value("SELECT id FROM languages WHERE language_code = 'en'");
        $page = ['slug' => 'faq', 'title' => 'Questions', 'content' => '<h2>Why?</h2>', 'lang_id' => $english, 'in_menu' => 1];

        self::assertStringContainsString('msg=page_published', $admin->submit('admin/pages/actions/add.php', $page, 'admin/pages/add.php')->location);
        self::assertStringContainsString('<h2>Why?</h2>', $this->guest()->get('page.php?s=faq')->body);
        self::assertStringContainsString('page.php?s=faq', $this->guest()->get('login.php')->body);

        $id = $this->app->value("SELECT id FROM pages WHERE slug = 'faq'");
        $admin->submit('admin/pages/actions/update.php', ['pageid' => $id, 'slug' => 'faq', 'in_menu' => 0], "admin/pages/edit.php?pageid={$id}");
        self::assertStringNotContainsString('page.php?s=faq', $this->guest()->get('login.php')->body);
        self::assertSame(200, $this->guest()->get('page.php?s=faq')->status, 'Hidden pages still have a link');
    }

    public function testPagesOfAnOldVersionStayInTheFooter(): void
    {
        $this->app->query("INSERT INTO pages (slug, deletable) VALUES ('secret', 1)");
        $this->translate('about');
        $this->translate('secret', 'Secret');
        $this->app->query("UPDATE settings SET setting_value = '2' WHERE setting_key = 'db_version'");
        $this->app->query('ALTER TABLE pages DROP COLUMN in_menu');

        $body = $this->guest()->get('login.php')->body;

        self::assertStringContainsString('page.php?s=about', $body);
        self::assertStringNotContainsString('page.php?s=secret', $body, 'Pages without a link must not appear after an update');
        self::assertCount(1, $this->app->query("SHOW COLUMNS FROM pages LIKE 'in_menu'"));
    }

    public function testFileOfSomeoneElseHasAProperErrorPage(): void
    {
        $id = $this->loggedInUser('bob')->upload()->json('file_id');
        $response = $this->loggedInUser('eve')->get("edit.php?file_id={$id}");

        self::assertSame(403, $response->status);
        self::assertStringContainsString('css/website.css?v=', $response->body);
        self::assertStringNotContainsString('id="days"', $response->body);
    }

    #[DataProvider('pages')]
    public function testPageUsesTheNewDesign(string $page, bool $as_guest): void
    {
        $this->setting('public_upload', '1');
        $this->translate('about');
        $bob = $this->loggedInUser('bob');
        $id = $bob->upload()->json('file_id');
        $response = ($as_guest ? $this->guest() : $bob)->get(str_replace('{file}', $id, $page));
        $body = $response->body;

        self::assertSame(200, $response->status);
        self::assertStringContainsString('css/website.css?v=', $body);
        self::assertSame(1, preg_match_all('/<h1[ >]/', $body), 'Every page has one heading');
        self::assertStringNotContainsString('class="fa', $body);

        preg_match_all('#<(?:script|link|img)[^>]+(?:src|href)="([^"]+)"#', $body, $files);

        foreach ($files[1] as $file) {
            self::assertMatchesRegularExpression('#^(' . preg_quote($this->app->url) . '|data:)#', $file, 'Files of other servers are not needed');
        }

        preg_match_all('/ id="([^"]+)"/', $body, $ids);
        self::assertSame([], array_keys(array_filter(array_count_values($ids[1]), fn($count) => $count > 1)), 'Ids are unique');
    }

    public static function pages(): array
    {
        $guest = ['index.php', 'login.php', 'signup.php', 'forgot-password.php', 'resend-activation.php', 'activate.php', 'expire.php', 'maintenance.php', 'supported.php', 'page.php?s=about', 'download.php?file_id={file}', 'reportabuse.php?file_id={file}', 'delete.php'];
        $user = ['index.php', 'profile/my_files.php', 'profile/account.php', 'profile/auth.php', 'edit.php?file_id={file}', 'download.php?file_id={file}'];
        $pages = [];

        foreach ($guest as $page) {
            $pages["guest {$page}"] = [$page, true];
        }

        foreach ($user as $page) {
            $pages["user {$page}"] = [$page, false];
        }

        return $pages;
    }

    /**
     * Guests saw the limit of the installation, but the server used the one of their role
     */
    public function testUploadPageShowsTheLimitOfTheRole(): void
    {
        $this->setting('public_upload', '1');
        $this->app->query("UPDATE roles SET size_limit = '500 KB' WHERE id = 2");

        try {
            self::assertStringContainsString('Up to 500 KB per file', $this->guest()->get('index.php')->body);
            self::assertStringContainsString('Up to 150 MB per file', $this->loggedInUser('bob')->get('index.php')->body);
        } finally {
            $this->app->query("UPDATE roles SET size_limit = '50 MB' WHERE id = 2");
        }
    }

    public function testMyFilesOnlyShowsOwnFiles(): void
    {
        $bob = $this->loggedInUser('bob');
        $bob->upload('first.txt', 'one');
        $bob->upload('second.csv', "a,b\n1,2\n");
        $this->loggedInUser('eve')->upload('secret.txt', 'two');
        $this->app->query("UPDATE files SET uploaded_at = '2020-01-01' WHERE file_data LIKE '%first.txt%'");

        self::assertSame(['second.csv', 'first.txt'], $this->files($bob));
        self::assertSame(['first.txt', 'second.csv'], $this->files($bob, 'sort=name'));
        self::assertSame(['first.txt'], $this->files($bob, 'search=FIRST'));
        self::assertSame([], $this->files($bob, 'search=secret'));
        self::assertSame([], $this->files($bob, 'type=image'));
        self::assertCount(2, $this->files($bob, 'search[]=a&user_id=1&sort=x&page=99'));
        self::assertStringNotContainsString('secret.txt', $bob->get('index.php')->body);
    }

    public function testExpirySettingsAreShown(): void
    {
        $bob = $this->loggedInUser('bob');
        $id = $bob->upload()->json('file_id');
        self::assertStringContainsString('Never', $bob->get('profile/my_files.php')->body);

        $bob->submit('actions/update_file.php?action=delete_settings', ['file_id' => $id, 'days' => 3, 'downloads' => 7], "edit.php?file_id={$id}");
        $date = date('Y-m-d', time() + 3 * 24 * 3600);

        self::assertStringContainsString($date, $bob->get('profile/my_files.php')->body);
        self::assertStringContainsString('0 / 7', $bob->get('profile/my_files.php')->body);
        self::assertStringContainsString($date, $this->guest()->get("download.php?file_id={$id}")->body);
        self::assertMatchesRegularExpression('/value="3" id="days"/', $bob->get("edit.php?file_id={$id}")->body);
    }

    public function testOnlyTheOwnerSeesTheSettingsOnTheDownloadPage(): void
    {
        $bob = $this->loggedInUser('bob');
        $page = 'download.php?file_id=' . $bob->upload()->json('file_id');

        self::assertStringContainsString('/edit.php?file_id=', $bob->get($page)->body);
        self::assertStringNotContainsString('/edit.php?file_id=', $this->guest()->get($page)->body);
        self::assertStringNotContainsString('/edit.php?file_id=', $this->loggedInUser('eve')->get($page)->body);
    }

    public function testNameOfAFileIsEscaped(): void
    {
        $bob = $this->loggedInUser('bob');
        $id = $bob->upload()->json('file_id');
        $data = json_decode($this->app->value('SELECT file_data FROM files'), true);
        $data['filename'] = '"><script>alert(1)</script>.txt';
        $this->app->query('UPDATE files SET file_data = ?', [json_encode($data)]);

        foreach (['index.php', 'profile/my_files.php', "download.php?file_id={$id}", "edit.php?file_id={$id}", "reportabuse.php?file_id={$id}"] as $page) {
            $body = $bob->get($page)->body;
            self::assertStringContainsString('&lt;script&gt;alert(1)', $body, $page);
            self::assertStringNotContainsString('<script>alert(1)', $body, $page);
        }
    }

    public function testFormKeepsItsValuesAfterAnError(): void
    {
        $body = $this->guest()->submit('signup.php', ['username' => 'b"o@b', 'email' => 'bob@example.com', 'password' => 'secret'], 'signup.php')->body;

        self::assertStringContainsString('value="b&quot;o@b"', $body);
        self::assertStringContainsString('value="bob@example.com"', $body);
        self::assertStringNotContainsString('secret', $body);
    }

    public function testLanguageAndThemeLinksStayOnThePage(): void
    {
        $id = $this->loggedInUser('bob')->upload()->json('file_id');

        $body = $this->guest()->get("download.php?file_id={$id}&msg=x&theme=light")->body;

        self::assertStringContainsString("href=\"?theme=dark&amp;file_id={$id}\"", $body);
        self::assertStringContainsString("href=\"?lang=ar&amp;file_id={$id}\"", $body);
    }

    public function testMenuFitsTheAccount(): void
    {
        $bob = $this->loggedInUser('bob')->get('index.php')->body;
        self::assertStringContainsString('profile/account.php', $bob);
        self::assertStringNotContainsString('admin/index.php', $bob);
        self::assertStringContainsString('admin/index.php', $this->admin()->get('index.php')->body);

        $this->setting('disable_signup', '1');
        self::assertStringNotContainsString('signup.php', $this->guest()->get('login.php')->body);
    }

    public function testVideoAndAudioHaveAPreview(): void
    {
        $bob = $this->loggedInUser('bob');
        $id = $bob->upload()->json('file_id');

        foreach (['video/mp4' => '<video', 'audio/mpeg' => '<audio', 'image/png' => 'file-preview-image', 'image/svg+xml' => null, 'text/html' => null] as $type => $element) {
            $data = json_decode($this->app->value('SELECT file_data FROM files'), true);
            $this->app->query('UPDATE files SET file_data = ?', [json_encode(['filetype' => $type] + $data)]);
            $body = $this->guest()->get("download.php?file_id={$id}")->body;

            $element
                ? self::assertStringContainsString($element, $body)
                : self::assertStringNotContainsString('class="file-preview', $body, $type);
        }
    }

    /**
     * Browsers used the design of the old version after an update
     */
    public function testBrowsersLoadNewFilesAfterAnUpdate(): void
    {
        $files = function (string $page, bool $is_admin = false): array {
            $body = ($is_admin ? $this->admin() : $this->guest())->get($page)->body;
            preg_match_all('#(?:href|src)="' . preg_quote($this->app->url, '#') . '/(assets/[^"?]+\.(?:css|js))(\?v=\d+)?"#', $body, $matches, PREG_SET_ORDER);

            return array_map(fn($match) => $match[2] ?? '', array_column($matches, null, 1));
        };

        $before = $files('login.php');
        self::assertGreaterThan(3, count($before));
        self::assertNotContains('', $before);
        self::assertNotContains('', $files('admin/custom/view.php', true));

        touch($this->app->path('assets/css/app.css'), time() + 100);
        $after = $files('login.php');
        self::assertNotSame($before['assets/css/app.css'], $after['assets/css/app.css']);
        self::assertSame($before['assets/js/site.js'], $after['assets/js/site.js']);
        self::assertSame(200, $this->guest()->get('assets/css/app.css' . $after['assets/css/app.css'])->status);
    }
}
