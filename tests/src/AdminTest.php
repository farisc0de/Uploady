<?php

namespace Uploady\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use Uploady\Tests\Support\App;
use Uploady\Tests\Support\Browser;
use Uploady\Tests\Support\Response;
use Uploady\Tests\Support\TestCase;

final class AdminTest extends TestCase
{
    private function addUser(Browser $admin, string $username, array $fields = []): Response
    {
        return $admin->submit('admin/users/actions/new.php', $fields + [
            'username' => $username,
            'email' => "{$username}@example.com",
            'password' => App::PASSWORD,
            'role' => 1,
            'is_active' => 1,
        ], 'admin/users/new.php');
    }

    /**
     * Every PHP file that is not included by another page
     */
    public static function adminPages(): array
    {
        $folder = realpath(getenv('UPLOADY_TEST_SOURCE') ?: __DIR__ . '/../../uploady') . DIRECTORY_SEPARATOR;
        $pages = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("{$folder}admin")) as $file) {
            $page = str_replace('\\', '/', substr($file->getPathname(), strlen($folder)));

            // The abuse pages are not finished and nothing links to them
            if ($file->getExtension() === 'php' && !preg_match('#/(components|abuse|\w+/logic)/|(session|homeLogic)\.php#', $page)) {
                $pages[$page] = [$page];
            }
        }

        return $pages;
    }

    #[DataProvider('adminPages')]
    public function testAdminPageIsOnlyForAdmins(string $page): void
    {
        $bob = $this->loggedInUser('bob');

        foreach ([[$this->guest(), 'login.php'], [$bob, 'index.php']] as [$browser, $location]) {
            self::assertSame($location, $browser->get($page)->location);
            self::assertSame($location, $browser->post($page)->location);
        }
    }

    #[DataProvider('pagesWithoutParameters')]
    public function testAdminPageOpens(string $page): void
    {
        $response = $this->admin()->get("admin/{$page}");

        self::assertSame(200, $response->status);
        self::assertStringContainsString('</html>', $response->body);
    }

    public static function pagesWithoutParameters(): array
    {
        return array_map(fn($page) => [$page], [
            'index.php', 'users/view.php', 'users/new.php', 'users/edit.php?id=1', 'roles/view.php', 'roles/new.php',
            'roles/edit.php?id=1', 'files/view.php', 'pages/view.php', 'pages/add.php', 'pages/edit.php?pageid=1',
            'translations/view.php', 'translations/new.php', 'languages/view.php', 'languages/edit.php?lang=en',
            'languages/edit.php?lang=it', 'settings/view.php', 'custom/view.php',
        ]);
    }

    #[DataProvider('unknownItems')]
    public function testUnknownItemShowsAnError(string $page): void
    {
        self::assertStringContainsString('msg=error', $this->admin()->get("admin/{$page}")->location);
    }

    public static function unknownItems(): array
    {
        return array_map(fn($page) => [$page], [
            'users/edit.php?id=999', 'users/edit.php', 'roles/edit.php?id=999', 'pages/edit.php?pageid=999',
            'translations/edit.php?id=999', 'languages/edit.php?lang=zz',
        ]);
    }

    /**
     * Every visible field needs a label for screen readers, and every label a field
     */
    #[DataProvider('pagesWithForms')]
    public function testFormFieldsHaveLabels(string $page): void
    {
        $id = $this->loggedInUser('bob')->upload()->json('file_id');
        $document = new \DOMDocument();
        @$document->loadHTML($this->admin()->get(str_replace('{file}', $id, $page))->body);
        $xpath = new \DOMXPath($document);
        $problems = [];

        foreach ($xpath->query('//input[not(@type="hidden") and not(@type="submit")] | //select | //textarea') as $field) {
            $fieldId = $field->getAttribute('id');

            if ($fieldId === '' || !$xpath->query("//label[@for='{$fieldId}']")->length) {
                $problems[] = "field {$field->getAttribute('name')}{$fieldId}";
            }
        }

        foreach ($xpath->query('//label') as $label) {
            $for = $label->getAttribute('for');

            if (trim($label->textContent) === '' || !$xpath->query("//*[@id='{$for}']")->length) {
                $problems[] = "label for {$for}";
            }
        }

        self::assertSame([], $problems);
    }

    public static function pagesWithForms(): array
    {
        return array_map(fn($page) => [$page], [
            'admin/settings/view.php', 'admin/users/new.php', 'admin/users/edit.php?id=1', 'admin/users/view.php',
            'admin/roles/new.php', 'admin/roles/edit.php?id=1', 'admin/roles/view.php', 'admin/files/view.php',
            'admin/pages/view.php', 'admin/translations/view.php', 'admin/translations/new.php',
            'admin/languages/edit.php?lang=en', 'reportabuse.php?file_id={file}',
        ]);
    }

    #[DataProvider('pagesWithAssets')]
    public function testScriptsAndStylesExist(string $page): void
    {
        $this->app->query("INSERT INTO pages_translation (id, page_id, language_id, title, content)
            SELECT 999, 1, id, 'About', '<p>Hello</p>' FROM languages WHERE language_code = 'en'");

        try {
            $admin = $this->admin();
            preg_match_all('#(?:src|href)="' . preg_quote($this->app->url) . '/([^"]+\.(?:js|css)(?:\?v=\d+)?)"#', $admin->get($page)->body, $files);
            self::assertNotEmpty($files[1]);

            foreach ($files[1] as $file) {
                self::assertSame(200, $admin->get($file)->status, $file);
            }
        } finally {
            $this->app->query('DELETE FROM pages_translation WHERE id = 999');
        }
    }

    public static function pagesWithAssets(): array
    {
        return array_map(fn($page) => [$page], [
            'index.php', 'page.php?s=about', 'admin/index.php', 'admin/translations/new.php', 'admin/translations/edit.php?id=999',
        ]);
    }

    public function testRoleOfANewUserCanBeSelected(): void
    {
        self::assertMatchesRegularExpression('/<select [^>]*name="role"/', $this->admin()->get('admin/users/new.php')->body);

        $this->addUser($this->admin(), 'boss', ['role' => 3]);

        $this->assertCanUseAdminPanel($this->loggedIn('boss'));
    }

    public function testOwnerEmailCanBeChanged(): void
    {
        $admin = $this->admin();
        $email = fn() => $this->app->value("SELECT setting_value FROM settings WHERE setting_key = 'owner_email'");
        $save = fn(string $value) => $admin->submit('admin/settings/actions/edit.php', ['owner_email' => $value], 'admin/settings/view.php')->location;

        self::assertStringContainsString('name="owner_email"', $admin->get('admin/settings/view.php')->body);
        self::assertStringEndsWith('msg=settings_updated', $save('owner@example.com'));
        self::assertSame('owner@example.com', $email());
        self::assertStringEndsWith('msg=invalid_email', $save('owner'));
        self::assertSame('owner@example.com', $email());
    }

    public function testAccountsHaveTheirOwnApiKey(): void
    {
        $admin = $this->admin();
        $this->addUser($admin, 'bob');
        $this->addUser($admin, 'eve');

        self::assertNotEmpty($this->user('bob', 'api_key'));
        self::assertNotSame($this->user('bob', 'api_key'), $this->user('eve', 'api_key'));
        $this->loggedIn('bob');
    }

    public function testAccountCannotUseTheNameOrEmailOfAnotherOne(): void
    {
        $admin = $this->admin();
        $id = $this->createUser('bob');
        $this->createUser('eve');

        self::assertStringContainsString('msg=already_exists', $this->addUser($admin, 'bob')->location);
        self::assertStringContainsString('msg=already_exists', $this->addUser($admin, 'new', ['email' => 'bob@example.com'])->location);
        self::assertStringContainsString('msg=already_exists', $admin->submit('admin/users/actions/update.php', [
            'id' => $id, 'username' => 'eve', 'email' => 'bob@example.com', 'password' => '',
        ], 'admin/users/view.php')->location);
    }

    public function testAdminCanEditAUserButNotTheOwnRole(): void
    {
        $admin = $this->admin();
        $id = $this->createUser('bob');
        $edit = fn(int $id, string $username) => $admin->submit('admin/users/actions/update.php', [
            'id' => $id, 'username' => $username, 'email' => "{$username}@example.com", 'password' => '',
            'role' => 2, 'is_active' => 0, 'otp_status' => 1,
        ], 'admin/users/view.php');

        $edit($id, 'robert');
        self::assertSame(2, $this->user('robert', 'role'));
        self::assertSame(0, $this->user('robert', 'is_active'));
        self::assertSame(0, $this->user('robert', 'otp_status'), 'Only the fields of the form can be changed');

        $edit(1, App::ADMIN);
        self::assertSame(3, $this->user(App::ADMIN, 'role'));
        $this->assertCanUseAdminPanel($admin);
    }

    public function testDeletingAUserDeletesTheFiles(): void
    {
        $this->loggedInUser('bob')->upload();
        $this->loggedInUser('eve')->upload();
        $admin = $this->admin();
        $id = $this->user('bob', 'id');

        $admin->post('admin/users/actions/delete.php', ['csrf' => 'wrong', 'userid' => [$id]]);
        self::assertSame(1, $this->countFiles('bob'));

        $admin->submit('admin/users/actions/delete.php', ['userid' => [$id]], 'admin/users/view.php');
        self::assertNull($this->user('bob', 'id'));
        self::assertSame(0, $this->countFiles('bob'));
        self::assertSame([], $this->filesOnDisk('bob'));
        self::assertCount(1, $this->filesOnDisk('eve'));

        $admin->submit('admin/users/actions/delete.php', ['userid' => [1]], 'admin/users/view.php');
        self::assertNotNull($this->user(App::ADMIN, 'id'), 'Admins can not delete themselves');
    }

    public function testDeletingAFileRemovesItFromTheDisk(): void
    {
        $id = $this->loggedInUser('bob')->upload()->json('file_id');

        $this->admin()->submit('admin/files/actions/delete.php', ['fileid' => [$id]], 'admin/files/view.php');

        self::assertSame(0, $this->countFiles());
        self::assertSame([], $this->filesOnDisk('bob'));
    }

    public function testUpdateDoesNotOpenTheInstallerAgain(): void
    {
        $this->app->resetEnvironment();

        self::assertSame('login.php', $this->guest()->get('index.php')->location);
        self::assertStringContainsString("'production'", file_get_contents($this->app->path('config/environment.php')));

        $this->app->resetEnvironment();
        $users = $this->app->value('SELECT COUNT(*) FROM users');
        $response = $this->guest()->post('install.php', [
            'username' => 'evil', 'email' => 'evil@example.com', 'password' => App::PASSWORD,
        ]);

        self::assertSame(302, $response->status);
        self::assertSame($users, $this->app->value('SELECT COUNT(*) FROM users'));
    }

    public function testAdminCanTurnMaintenanceModeOff(): void
    {
        $this->setting('maintenance_mode', '1');

        foreach (['index.php', 'signup.php', 'signup.php?maintenance.php', 'signup.php/admin/'] as $page) {
            self::assertSame('maintenance.php', $this->guest()->get($page)->location);
        }

        $admin = $this->admin();
        $admin->submit('admin/settings/actions/edit.php', ['maintenance_mode' => 0], 'admin/settings/view.php');

        self::assertSame(200, $this->guest()->get('signup.php')->status);
    }

    public function testLanguageWithoutAFileIsShownInEnglish(): void
    {
        $admin = $this->admin();
        $file = $this->app->path('uploads/settings/languages/fr.json');
        $admin->submit('admin/languages/actions/changeStatus.php', ['lang' => 'fr', 'status' => 'active'], 'index.php');
        self::assertFileExists($file);
        self::assertStringContainsString('lang="fr"', $this->guest()->get('login.php?lang=fr')->body);

        unlink($file);

        self::assertStringContainsString('lang="en"', $this->guest()->get('login.php?lang=fr')->body);
    }

    #[DataProvider('customCode')]
    public function testCustomCodeIsSavedInTheUploadFolder(string $type, string $code): void
    {
        $admin = $this->admin();
        $save = fn(string $button) => $admin->submit('admin/custom/actions/save.php', ['button' => $button, 'editor' => $code], 'admin/custom/view.php')->body;
        $default = $this->app->path("assets/{$type}/custom.{$type}");
        $before = file_get_contents($default);

        self::assertSame('success', $save($type));
        self::assertSame('error', $save('php'));
        self::assertSame($before, file_get_contents($default), 'An update replaces this file');

        preg_match("#{$this->app->url}/(uploads/settings/custom\.{$type}\?v=\d+)\"#", $this->guest()->get('supported.php')->body, $link);
        self::assertSame($code, $this->guest()->get($link[1])->body);
        self::assertStringContainsString(htmlspecialchars($code, ENT_QUOTES), $admin->get('admin/custom/view.php')->body);
    }

    public static function customCode(): array
    {
        return [['js', 'if (1 < 2) { document.title += "</div><b>&amp;"; }'], ['css', 'body > p::before { content: "<"; }']];
    }

    /**
     * Custom scripts could read passwords, or stop the admin from logging in
     */
    public function testCustomScriptsDoNotRunOnPagesWithPasswords(): void
    {
        $bob = $this->loggedInUser('bob');
        $id = $bob->upload()->json('file_id');
        $this->createUser('carl', ['otp_status' => 1, 'otp_secret' => 'JBSWY3DPEHPK3PXP']);
        $carl = $this->guest();
        $carl->login('carl');
        $guest = $this->guest();
        $private = [
            [$guest, 'login.php'], [$guest, 'signup.php'], [$guest, 'forgot-password.php'], [$guest, 'resend-activation.php'],
            [$carl, 'auth.php'], [$bob, 'profile/account.php'], [$bob, 'profile/auth.php'],
        ];

        foreach ($private as [$browser, $page]) {
            $response = $browser->get($page);
            self::assertSame(200, $response->status, $page);
            self::assertStringNotContainsString('custom.js', $response->body, $page);
            self::assertStringContainsString('custom.css', $response->body, $page);
        }

        foreach ([[$guest, 'supported.php'], [$guest, "download.php?file_id={$id}"], [$bob, 'index.php'], [$bob, 'profile/my_files.php']] as [$browser, $page]) {
            self::assertStringContainsString('custom.js', $browser->get($page)->body, $page);
        }

        $bob->submit('actions/update_file.php?action=password', ['file_id' => $id, 'password' => 'secret123'], 'index.php');
        self::assertStringNotContainsString('custom.js', $guest->get("download.php?file_id={$id}")->body, 'The password of a file');
    }

    public function testSafeModeTurnsCustomCodeOff(): void
    {
        $this->createUser('bob');
        $browser = $this->guest();
        $body = $browser->get('login.php?safe=1')->body;
        self::assertStringNotContainsString('custom.css', $body);
        self::assertStringContainsString('class="safe-mode"', $body);

        // It stays on after the login, but only for this visitor
        $browser->login('bob');
        self::assertDoesNotMatchRegularExpression('/custom\.(css|js)/', $browser->get('index.php')->body);
        self::assertStringContainsString('custom.css', $this->guest()->get('login.php')->body);

        self::assertStringContainsString('custom.js', $browser->get('index.php?safe=0')->body);
        self::assertStringContainsString('custom.css', $browser->get('index.php')->body);
        self::assertStringContainsString('custom.css', $browser->get('index.php?safe[]=1')->body);
    }

    public function testCustomCodeOfOldVersionsIsStillUsed(): void
    {
        $file = $this->app->path('assets/css/custom.css');
        $before = file_get_contents($file);
        file_put_contents($file, 'body { color: red; }');

        try {
            self::assertStringContainsString("{$this->app->url}/assets/css/custom.css?v=", $this->guest()->get('login.php')->body);
            self::assertStringContainsString('body { color: red; }', $this->admin()->get('admin/custom/view.php')->body);
        } finally {
            file_put_contents($file, $before);
        }
    }

    public function testOnlyChangedTextsAreSaved(): void
    {
        $admin = $this->admin();
        $file = $this->app->path('uploads/settings/languages/it.json');
        $save = fn(array $texts) => $admin->submit('admin/languages/actions/edit.php', ['lang' => 'it', 'update_general' => ''] + $texts, 'admin/languages/edit.php?lang=it')->location;
        $italian = json_decode(file_get_contents($this->app->path('languages/it.json')), true)['general'];

        // This one has an apostrophe
        $unchanged = ['general_account_settings' => $italian['account_settings']];
        self::assertStringEndsWith('msg=language_updated', $save($unchanged + ['general_welcome_back' => 'Ciao "amico"', 'general_drop_files' => 'Qui']));
        self::assertSame(
            ['general' => ['welcome_back' => 'Ciao &quot;amico&quot;', 'drop_files' => 'Qui']],
            json_decode(file_get_contents($file), true)
        );
        self::assertStringContainsString('Ciao &quot;amico&quot;', $this->guest()->get('login.php?lang=it')->body);
        self::assertStringContainsString('"drop_files":"Qui"', $admin->get('index.php?lang=it')->body);
        self::assertStringNotContainsString('Ciao', $this->guest()->get('login.php?lang=en')->body);

        $save(['general_welcome_back' => $italian['welcome_back'], 'general_drop_files' => $italian['drop_files']]);
        self::assertSame('{}', file_get_contents($file));
    }

    public function testNewLanguageCanBeTranslated(): void
    {
        $admin = $this->admin();
        $admin->submit('admin/languages/actions/changeStatus.php', ['lang' => 'fr', 'status' => 'active'], 'index.php');
        $admin->submit('admin/languages/actions/edit.php', ['lang' => 'fr', 'update_general' => '', 'general_welcome_back' => 'Bienvenue'], 'admin/languages/edit.php?lang=fr');

        $page = $this->guest()->get('login.php?lang=fr')->body;
        self::assertStringContainsString('lang="fr"', $page);
        self::assertStringContainsString('Bienvenue', $page);
        self::assertFileDoesNotExist($this->app->path('languages/fr.json'));
    }

    public function testSettingsAreStoredWithoutChanges(): void
    {
        $password = 'p&"<w\'d>';

        $this->admin()->submit('admin/settings/actions/edit.php', ['smtp_password' => $password], 'admin/settings/view.php');

        self::assertSame($password, $this->app->value("SELECT setting_value FROM settings WHERE setting_key = 'smtp_password'"));
        self::assertStringContainsString(
            'value="' . htmlspecialchars($password, ENT_QUOTES) . '"',
            $this->admin()->get('admin/settings/view.php')->body
        );
    }

    #[DataProvider('invalidForms')]
    public function testInvalidFormShowsAnError(string $action, array $fields, string $error): void
    {
        $response = $this->admin()->submit("admin/{$action}", $fields, 'admin/users/view.php');

        self::assertStringEndsWith("msg={$error}", $response->location);
    }

    public static function invalidForms(): array
    {
        return [
            'long setting' => ['settings/actions/edit.php', ['description' => str_repeat('a', 226)], 'too_long'],
            'size of a new role' => ['roles/new.php', ['role_name' => 'Test', 'size_limit' => 'a lot'], 'invalid_size'],
            'size of a role' => ['roles/actions/update.php', ['id' => 1, 'role_name' => 'User', 'size_limit' => ''], 'invalid_size'],
            'existing page' => ['pages/actions/add.php', ['slug' => 'about'], 'already_exists'],
            'page without a name' => ['pages/actions/add.php', ['slug' => ''], 'error'],
            'translation without a page' => ['translations/actions/new.php', ['lang_id' => 'Select language', 'page_id' => 'x'], 'error'],
        ];
    }

    #[DataProvider('actionsWithToken')]
    public function testActionNeedsCsrfToken(string $method, string $action, array $fields = []): void
    {
        $admin = $this->admin();

        $response = $method === 'GET' ? $admin->get("admin/{$action}") : $admin->post("admin/{$action}", ['csrf' => 'wrong'] + $fields);

        self::assertTrue($response->status === 403 || str_contains($response->location, 'msg=csrf'));
        self::assertSame([], glob($this->app->path('uploads/settings/custom.*')));
    }

    public static function actionsWithToken(): array
    {
        return [
            ['POST', 'custom/actions/save.php', ['button' => 'js', 'editor' => 'alert(1)']],
            ['POST', 'settings/actions/edit.php'],
            ['POST', 'settings/actions/test_email.php'],
            ['POST', 'users/actions/new.php'],
            ['POST', 'users/actions/update.php'],
            ['POST', 'users/actions/delete.php'],
            ['POST', 'files/actions/delete.php'],
            ['POST', 'pages/actions/add.php'],
            ['POST', 'pages/actions/update.php'],
            ['POST', 'pages/actions/delete.php'],
            ['POST', 'roles/new.php'],
            ['POST', 'roles/actions/update.php'],
            ['POST', 'translations/actions/new.php'],
            ['POST', 'translations/actions/edit.php'],
            ['POST', 'translations/actions/delete.php'],
            ['POST', 'languages/actions/edit.php'],
            ['POST', 'languages/actions/changeStatus.php', ['lang' => 'it', 'status' => 'inactive']],
        ];
    }
}
