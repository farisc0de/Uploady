<?php

namespace Uploady\Tests;

use Uploady\Tests\Support\TestCase;

/**
 * Google must not get links and names of private files, or see passwords
 */
final class GooglePrivacyTest extends TestCase
{
    private const SCRIPTS = '/googletagmanager\.com|googlesyndication\.com|gtag\(/';

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['adsense_status' => '1', 'analytics_status' => '1', 'adsense_client_code' => '123', 'analytics_code' => 'G-TEST'] as $key => $value) {
            $this->setting($key, $value);
        }
    }

    protected function tearDown(): void
    {
        foreach (['adsense_status' => '0', 'analytics_status' => '0', 'adsense_client_code' => '', 'analytics_code' => ''] as $key => $value) {
            $this->setting($key, $value);
        }

        parent::tearDown();
    }

    public function testGoogleIsOnlyOnPagesWithoutPrivateLinks(): void
    {
        $bob = $this->loggedInUser('bob', ['reset_hash' => hash('sha256', 'token'), 'created_at' => gmdate('Y-m-d H:i:s')]);
        $file = $bob->upload('secret plan.txt');
        $id = $file->json('file_id');
        $guest = $this->guest();
        $this->setting('public_upload', '1');

        foreach (['index.php', 'supported.php', 'page.php?s=about'] as $page) {
            $response = $guest->get($page);
            self::assertStringContainsString('googletagmanager.com/gtag/js?id=G-TEST', $response->body, $page);
            self::assertStringContainsString('client=ca-pub-123', $response->body, $page);
        }

        $private = [
            [$guest, "download.php?file_id={$id}"], [$guest, "reportabuse.php?file_id={$id}"], [$guest, 'login.php'], [$guest, 'signup.php'],
            [$guest, 'forgot-password.php'], [$guest, 'reset.php?token=token'], [$guest, 'activate.php?token=abc'], [$guest, 'request.php?r=aaaaaaaaaa'],
            [$bob, "edit.php?file_id={$id}"], [$bob, 'profile/my_files.php'], [$bob, 'profile/account.php'], [$bob, 'profile/requests.php'],
        ];

        foreach ($private as [$browser, $page]) {
            $response = $browser->get($page);
            self::assertStringContainsString('</html>', $response->body, $page);
            self::assertDoesNotMatchRegularExpression(self::SCRIPTS, $response->body, $page);
        }
    }

    /**
     * The next page would get the full address of a download page as the previous page
     */
    public function testPagesDoNotPassOnTheirAddress(): void
    {
        $id = $this->loggedInUser('bob')->upload()->json('file_id');
        $meta = '<meta name="referrer" content="strict-origin">';

        self::assertStringContainsString($meta, strstr($this->guest()->get("download.php?file_id={$id}")->body, '<link', true));
        self::assertStringContainsString($meta, strstr($this->admin()->get('admin/files/view.php')->body, '<link', true));
    }
}
