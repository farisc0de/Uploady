<?php

namespace Uploady\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use Uploady\Tests\Support\App;
use Uploady\Tests\Support\TestCase;

final class AdminUsersTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createUser('anna', ['role' => 2]);
        $this->createUser('ben', ['is_active' => 0, 'activation_hash' => hash('sha256', 'token')]);
        $this->createUser('carl', ['is_active' => 0, 'email' => 'carl_100%@example.com']);
    }

    /**
     * The usernames on the page in their order
     */
    private function names(string $query): array
    {
        $page = $this->admin()->get("admin/users/view.php?{$query}");
        self::assertSame(200, $page->status);
        preg_match_all('#class="fw-semibold[^>]*>([^<]*)</a>#', $page->body, $names);

        return $names[1];
    }

    #[DataProvider('filters')]
    public function testUsersCanBeFiltered(string $query, array $names): void
    {
        self::assertSame($names, $this->names($query));
    }

    public static function filters(): array
    {
        return [
            'all' => ['', ['admin', 'anna', 'ben', 'carl']],
            'part of a name' => ['search=an', ['anna']],
            'part of an email' => ['search=CARL_100', ['carl']],
            'percent sign' => ['search=%25', ['carl']],
            'underscore' => ['search=_', ['carl']],
            'no result' => ['search=nobody', []],
            'SQL' => ['search=' . urlencode("' OR 1=1 -- "), []],
            'role' => ['role=2', ['anna']],
            'active' => ['status=active', ['admin', 'anna']],
            'pending' => ['status=pending', ['ben']],
            'deactivated' => ['status=deactivated', ['carl']],
            'several' => ['search=a&role=2&status=active', ['anna']],
            'descending' => ['sort=username&order=desc', ['carl', 'ben', 'anna', 'admin']],
            'unknown values' => ['role=x&status=x&sort=password&order=x&page=x', ['admin', 'anna', 'ben', 'carl']],
            'arrays' => ['search[]=a&role[]=1&status[]=a&sort[]=a&page[]=1', ['admin', 'anna', 'ben', 'carl']],
            'page that does not exist' => ['page=99', ['admin', 'anna', 'ben', 'carl']],
            'negative page' => ['page=-1', ['admin', 'anna', 'ben', 'carl']],
        ];
    }

    public function testListHasPages(): void
    {
        for ($i = 10; $i < 40; $i++) {
            $this->createUser("user{$i}");
        }

        self::assertCount(25, $this->names('search=user'));
        self::assertSame(['user35', 'user36', 'user37', 'user38', 'user39'], $this->names('search=user&page=2'));

        $page = $this->admin()->get('admin/users/view.php?search=user&page=2&msg=user_deleted&theme=dark')->body;
        self::assertStringContainsString('26–30 of 30', $page);
        self::assertStringContainsString('href="?page=1&amp;search=user"', $page, 'The links keep the filter, but not the message or the theme');
    }

    public function testFilesOfUsersAreCounted(): void
    {
        $this->loggedIn('anna')->upload();

        self::assertSame('anna', $this->names('sort=files&order=desc')[0]);
    }

    public function testValuesAreEscaped(): void
    {
        $script = '"><script>alert(1)</script>';

        foreach (['search', 'sort', 'status', 'page', 'x'] as $parameter) {
            $page = $this->admin()->get("admin/users/view.php?{$parameter}=" . urlencode($script))->body;
            self::assertStringNotContainsString('<script>alert', $page, $parameter);
        }
    }

    public function testMessageIsShown(): void
    {
        $admin = $this->admin();

        self::assertStringContainsString('alert-success', $admin->get('admin/users/view.php?msg=user_deleted')->body);
        self::assertStringContainsString('alert-danger', $admin->get('admin/users/view.php?msg=forbidden')->body);
        self::assertStringNotContainsString('class="alert', $admin->get('admin/users/view.php?msg=<b>unknown')->body);
    }

    public function testAdminPanelUsesTheSelectedLanguageAndTheme(): void
    {
        $admin = $this->admin();

        $page = $admin->get('admin/users/view.php?ui_lang=ar&theme=dark')->body;
        self::assertStringContainsString('<html dir="rtl" lang="ar" data-bs-theme="dark">', $page);
        self::assertStringContainsString('bootstrap.rtl.min.css', $page);
        self::assertStringContainsString('المستخدمون', $page);

        // This parameter is the language that is edited
        $admin->get('admin/languages/edit.php?lang=it');
        self::assertStringContainsString('lang="ar"', $admin->get('admin/users/view.php')->body);
    }

    public function testPageDoesNotLoadFilesFromOtherServers(): void
    {
        preg_match_all('#<(?:script|link|img)[^>]+(?:src|href)="([^"]+)"#', $this->admin()->get('admin/users/view.php')->body, $files);

        self::assertNotEmpty($files[1]);

        foreach ($files[1] as $file) {
            self::assertStringStartsWith($this->app->url, $file);
        }
    }
}
