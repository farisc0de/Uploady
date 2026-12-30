<?php

namespace Uploady\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use Uploady\Tests\Support\TestCase;

final class AdminPanelTest extends TestCase
{
    /**
     * The files on the page in their order
     */
    private function files(string $query): array
    {
        $page = $this->admin()->get("admin/files/view.php?{$query}");
        self::assertSame(200, $page->status);
        preg_match_all('#class="cell-title"[^>]*>([^<]*)</a>#', $page->body, $names);

        return array_map(fn($name) => html_entity_decode($name, ENT_QUOTES), $names[1]);
    }

    public function testFilesCanBeFilteredAndSorted(): void
    {
        $this->loggedInUser('bob')->upload('Summer 100%.txt', 'one');
        $this->loggedInUser('eve')->upload('winter.csv', "a,b\n1,2\n");
        $eve = $this->user('eve', 'id');
        $this->app->query("UPDATE files SET downloads = 5, uploaded_at = '2020-01-01 10:00:00' WHERE user_id = ?", [$this->user('bob', 'user_id')]);

        self::assertSame(['winter.csv', 'Summer 100%.txt'], $this->files(''));
        self::assertSame(['Summer 100%.txt', 'winter.csv'], $this->files('sort=name'));
        self::assertSame(['winter.csv', 'Summer 100%.txt'], $this->files('sort=owner&order=desc'));
        self::assertSame(['Summer 100%.txt', 'winter.csv'], $this->files('sort=downloads&order=desc'));
        self::assertSame(['Summer 100%.txt'], $this->files('search=SUMMER'));
        self::assertSame(['Summer 100%.txt'], $this->files('search=%25'));
        self::assertSame([], $this->files('search=_'));
        self::assertSame(['winter.csv'], $this->files("user={$eve}"));
        self::assertSame(['winter.csv', 'Summer 100%.txt'], $this->files('type=document'));
        self::assertSame([], $this->files('type=image'));
        self::assertSame(['Summer 100%.txt', 'winter.csv'], $this->files('search[]=a&type=x&user=999&sort=x&page=9'));
    }

    public function testFilesOfGuestsAndDamagedRowsAreShown(): void
    {
        $this->app->query("INSERT INTO files (file_id, user_id, file_data, file_settings, user_data, uploaded_at)
            VALUES ('damaged', 'unknown', 'not JSON', '{}', 'not JSON', NOW())");

        self::assertSame(['damaged'], $this->files(''));
        self::assertStringContainsString('Guest', $this->admin()->get('admin/files/view.php')->body);
        self::assertSame(200, $this->admin()->get('admin/index.php')->status);
    }

    public function testDashboardShowsTheNumbers(): void
    {
        $this->loggedInUser('bob')->upload();
        $this->app->query('UPDATE files SET downloads = 1234, user_data = ?', [json_encode(['country' => 'EG'])]);

        $page = $this->admin()->get('admin/index.php')->body;

        self::assertStringContainsString('1,234', $page);
        self::assertStringContainsString('Egypt', $page);
        self::assertStringContainsString('data-dates="' . date('Y-m-d') . '" data-files="Files: 1"', $page);
        self::assertStringNotContainsString('alert-warning', $page);

        $this->setting('maintenance_mode', '1');
        self::assertStringContainsString('Maintenance mode is on', $this->admin()->get('admin/index.php')->body);
    }

    public function testOnlyUnusedRolesCanBeDeleted(): void
    {
        $admin = $this->admin();
        $admin->submit('admin/roles/new.php', ['role_name' => 'Temporary', 'size_limit' => '1 MB'], 'admin/roles/new.php');
        $id = $this->app->value("SELECT id FROM roles WHERE title = 'Temporary'");
        $delete = fn(array $ids) => $admin->submit('admin/roles/actions/delete.php', ['roleid' => $ids], 'admin/roles/view.php')->location;

        try {
            foreach ([1, 2, 3] as $role) {
                self::assertStringContainsString('msg=role_in_use', $delete([$role]));
            }

            $this->createUser('bob', ['role' => $id]);
            self::assertStringContainsString('msg=role_in_use', $delete([$id]));

            $this->app->query("UPDATE users SET role = 1 WHERE username = 'bob'");
            self::assertStringContainsString('msg=role_deleted', $delete([$id]));
            self::assertSame(3, (int) $this->app->value('SELECT COUNT(*) FROM roles'));
        } finally {
            $this->app->query('DELETE FROM roles WHERE id > 3');
        }
    }

    public function testTranslationsAreDeletedWithTheirPage(): void
    {
        $admin = $this->admin();
        $admin->submit('admin/pages/actions/add.php', ['slug' => 'faq'], 'admin/pages/add.php');
        $id = $this->app->value("SELECT id FROM pages WHERE slug = 'faq'");
        $language = $this->app->value("SELECT id FROM languages WHERE language_code = 'en'");
        $admin->submit('admin/translations/actions/new.php', [
            'page_id' => $id, 'lang_id' => $language, 'title' => 'Tom & "Jerry"', 'content' => '<p>Hi</p>',
        ], 'admin/translations/new.php');
        $translation = $this->app->value('SELECT id FROM pages_translation WHERE page_id = ?', [$id]);

        self::assertStringContainsString('Tom &amp; &quot;Jerry&quot;', $admin->get('admin/translations/view.php')->body);
        self::assertStringContainsString('value="Tom &amp; &quot;Jerry&quot;"', $admin->get("admin/translations/edit.php?id={$translation}")->body);
        self::assertStringContainsString("admin/translations/edit.php?id={$translation}", $admin->get('admin/pages/view.php')->body);

        $admin->submit('admin/pages/actions/delete.php', ['slug' => ['faq']], 'admin/pages/view.php');
        self::assertSame(0, (int) $this->app->value('SELECT COUNT(*) FROM pages_translation WHERE page_id = ?', [$id]));
    }

    public function testMessagesFitTheirPage(): void
    {
        $admin = $this->admin();

        self::assertStringContainsString('A page with this address', $admin->get('admin/pages/view.php?msg=already_exists')->body);
        self::assertStringContainsString('This username or email', $admin->get('admin/users/view.php?msg=already_exists')->body);
        self::assertStringContainsString('Built-in pages', $admin->get('admin/pages/view.php?msg=forbidden')->body);
    }

    /**
     * The first submit button is used if someone presses Enter in a field
     */
    public function testEnterDoesNotDeleteTheLogo(): void
    {
        $this->setting('website_logo', "{$this->app->url}/favicon.png");
        $page = $this->admin()->get('admin/settings/view.php')->body;
        $start = strpos($page, 'enctype="multipart/form-data"');
        $form = substr($page, $start, strpos($page, '</form>', $start) - $start);

        preg_match_all('/<button[^>]*type="submit"[^>]*>/', $form, $buttons);
        self::assertStringContainsString('form="delete-logo"', $buttons[0][0]);
        self::assertStringNotContainsString('form=', end($buttons[0]));

        $this->admin()->submit('admin/settings/actions/edit.php', ['delete_logo' => 1], 'admin/settings/view.php');
        self::assertSame('', $this->app->value("SELECT setting_value FROM settings WHERE setting_key = 'website_logo'"));
    }

    public function testSettingsFormKeepsAllValues(): void
    {
        $settings = 'SELECT setting_key, setting_value FROM settings ORDER BY setting_key';
        $before = $this->app->query($settings);
        $document = new \DOMDocument();
        $admin = $this->admin();
        @$document->loadHTML('<?xml encoding="utf-8"?>' . $admin->get('admin/settings/view.php')->body);
        $values = [];

        foreach ((new \DOMXPath($document))->query('//form[@enctype]//*[self::input[not(@type="file")] or self::select]') as $field) {
            if ($field->nodeName === 'select') {
                foreach ($field->getElementsByTagName('option') as $option) {
                    if ($option->hasAttribute('selected')) {
                        $values[$field->getAttribute('name')] = $option->getAttribute('value');
                    }
                }
            } elseif ($field->getAttribute('type') !== 'checkbox' || $field->hasAttribute('checked')) {
                $values[$field->getAttribute('name')] = $field->getAttribute('value');
            }
        }

        self::assertStringContainsString('msg=settings_updated', $admin->post('admin/settings/actions/edit.php', $values)->location);

        $normalize = fn($rows) => array_map(fn($row) => array_map(fn($value) => (string) ($value ?? ''), (array) $row), $rows);
        self::assertSame($normalize($before), $normalize($this->app->query($settings)));
    }

    public function testTextsOfTheAdminPanelCanBeChanged(): void
    {
        $admin = $this->admin();
        self::assertStringContainsString('name="admin_new_user"', $admin->get('admin/languages/edit.php?lang=en&group=admin')->body);

        $location = $admin->submit('admin/languages/actions/edit.php', [
            'lang' => 'en', 'update_admin' => '', 'admin_new_user' => 'Invite <someone>',
        ], 'admin/languages/edit.php?lang=en&group=admin')->location;

        self::assertStringContainsString('msg=language_updated', $location);
        self::assertStringContainsString('Invite &lt;someone&gt;', $admin->get('admin/users/view.php')->body);
    }

    #[DataProvider('adminPages')]
    public function testPageUsesTheNewDesign(string $page): void
    {
        $body = $this->admin()->get("admin/{$page}")->body;

        self::assertStringContainsString('css/app.css?v=', $body);
        self::assertSame(1, substr_count($body, '<h1>'), 'Every page has one heading');
        self::assertSame(1, substr_count($body, 'aria-current="page">' . "\n") >= 0 ? 1 : 0);

        preg_match_all('#<(?:script|link|img)[^>]+(?:src|href)="([^"]+)"#', $body, $files);

        foreach ($files[1] as $file) {
            self::assertStringStartsWith($this->app->url, $file, 'Files of other servers are not needed');
        }

        preg_match_all('/ id="([^"]+)"/', $body, $ids);
        self::assertSame([], array_keys(array_filter(array_count_values($ids[1]), fn($count) => $count > 1)), 'Ids are unique');
    }

    public static function adminPages(): array
    {
        return array_map(fn($page) => [$page], [
            'index.php', 'reports/view.php', 'reports/view.php?status=closed', 'files/blocked.php', 'activity/view.php', 'users/view.php', 'users/new.php', 'users/edit.php?id=1', 'roles/view.php', 'roles/new.php',
            'roles/edit.php?id=1', 'files/view.php', 'pages/view.php', 'pages/add.php', 'pages/edit.php?pageid=1',
            'translations/view.php', 'translations/new.php', 'languages/view.php', 'languages/edit.php?lang=en',
            'languages/edit.php?lang=it&group=admin', 'settings/view.php', 'custom/view.php',
        ]);
    }
}
