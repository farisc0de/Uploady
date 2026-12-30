<?php

namespace Uploady\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use Uploady\Tests\Support\App;
use Uploady\Tests\Support\Browser;
use Uploady\Tests\Support\Response;
use Uploady\Tests\Support\TestCase;

final class EmailTest extends TestCase
{
    private const RESEND_LINK = '/resend-activation.php"';

    private function signUp(string $username): Response
    {
        return $this->guest()->submit('signup.php', [
            'username' => $username, 'email' => "{$username}@example.com", 'password' => App::PASSWORD,
        ]);
    }

    private function resend(string $email, ?Browser $browser = null): Response
    {
        return ($browser ?? $this->guest())->submit('resend-activation.php', ['email' => $email]);
    }

    /**
     * The page of the link in the last email
     */
    private function lastLink(): string
    {
        $mails = $this->app->mails();
        preg_match('#href="' . preg_quote($this->app->url) . '/([^"]+)"#', end($mails), $link);

        return $link[1];
    }

    private function report(string $id, array $fields = [], ?string $ip = null): string
    {
        $guest = $this->guest();
        $token = $guest->token("reportabuse.php?file_id={$id}");

        return $guest->post('actions/reportabuse.php', $fields + [
            'csrf' => $token, 'fileid' => $id, 'emailaddress' => 'someone@example.com',
            'abusetype' => 'illegal', 'fileabusenote' => 'Bad <b>file</b>', 'website' => '',
        ], $ip ? ["X-Forwarded-For: {$ip}"] : [])->location;
    }

    public function testAccountIsActivatedWithTheLinkInTheEmail(): void
    {
        self::assertStringContainsString('alert-success', $this->signUp('bob')->body);

        self::assertStringContainsString('To: bob@example.com', $this->app->mails()[0]);
        $this->guest()->get($this->lastLink());
        $this->loggedIn('bob');
    }

    public function testActivationEmailCanBeRequestedAgain(): void
    {
        $this->signUp('bob');
        $old = $this->lastLink();
        self::assertStringContainsString(self::RESEND_LINK, $this->guest()->login('bob')->body);

        $this->resend('bob@example.com');
        self::assertCount(2, $this->app->mails());

        $this->guest()->get($old);
        self::assertSame(0, $this->user('bob', 'is_active'), 'The old link still works');

        $this->guest()->get($this->lastLink());
        $this->loggedIn('bob');
    }

    public function testUserCanRequestANewEmailIfTheFirstOneFailed(): void
    {
        // Nothing listens on this port
        $this->setting('smtp_host', '127.0.0.1');
        $this->setting('smtp_port', '1');
        $this->setting('smtp_status', '1');
        $page = $this->signUp('bob')->body;
        self::assertStringContainsString('alert-danger', $page);
        self::assertStringContainsString(self::RESEND_LINK, $page);

        $hash = $this->user('bob', 'activation_hash');
        $this->resend('bob@example.com');
        self::assertSame($hash, $this->user('bob', 'activation_hash'), 'An email that was not sent replaced the link');

        $this->setting('smtp_status', '0');
        $this->resend('bob@example.com');
        $this->guest()->get($this->lastLink());
        $this->loggedIn('bob');
    }

    public function testResendDoesNotRevealWhichAccountsExist(): void
    {
        $this->createUser('new', ['is_active' => 0, 'activation_hash' => hash('sha256', 'token')]);
        $this->createUser('active');
        $this->createUser('deactivated', ['is_active' => 0]);
        $pages = [];

        foreach (['new@example.com', 'active@example.com', 'deactivated@example.com', 'nobody@example.com', 'new', ''] as $email) {
            $pages[] = preg_replace('/[0-9a-f]{64}/', '', $this->resend($email)->body);
        }

        self::assertCount(1, array_unique($pages));
        self::assertCount(1, $this->app->mails(), 'Only the new account gets an email');
        self::assertStringContainsString('To: new@example.com', $this->app->mails()[0]);
    }

    public function testDeactivatedUserCannotActivateTheAccount(): void
    {
        $this->signUp('bob');
        $link = $this->lastLink();
        $admin = $this->admin();
        $edit = fn(int $active) => $admin->submit('admin/users/actions/update.php', [
            'id' => $this->user('bob', 'id'), 'username' => 'bob', 'email' => 'bob@example.com', 'password' => '',
            'role' => 1, 'is_active' => $active,
        ], 'admin/users/view.php');

        $edit(0);
        self::assertNotNull($this->user('bob', 'activation_hash'), 'The account was never active, so the link must work');

        $edit(1);
        $edit(0);
        $this->guest()->get($link);
        $this->resend('bob@example.com');

        self::assertSame(0, $this->user('bob', 'is_active'));
        self::assertCount(1, $this->app->mails());
    }

    /**
     * Nobody can fill the inbox of someone else
     */
    #[DataProvider('formsThatSendEmails')]
    public function testEmailsToOneAccountAreLimited(string $page, array $columns): void
    {
        $this->createUser('bob', $columns);
        $bodies = [];

        for ($i = 0; $i < 5; $i++) {
            $body = $this->guest()->submit($page, ['email' => 'bob@example.com'])->body;
            $bodies[] = preg_replace('/[0-9a-f]{64}/', '', $body);
        }

        self::assertCount(3, $this->app->mails());
        self::assertCount(1, array_unique($bodies), 'The page reveals that the account exists');

        $this->app->query('UPDATE rate_limits SET expires_at = ?', [time()]);
        $this->guest()->submit($page, ['email' => 'bob@example.com']);
        self::assertCount(4, $this->app->mails(), 'The limit does not end after an hour');
    }

    #[DataProvider('formsThatSendEmails')]
    public function testRequestsOfOneVisitorAreLimited(string $page): void
    {
        for ($i = 1; $i <= 11; $i++) {
            $body = $this->guest()->submit($page, ['email' => "user{$i}@example.com"])->body;
            self::assertSame($i > 10, str_contains($body, 'alert-danger'), "request {$i}");
        }
    }

    public static function formsThatSendEmails(): array
    {
        return [
            'activation' => ['resend-activation.php', ['is_active' => 0, 'activation_hash' => str_repeat('a', 64)]],
            'password reset' => ['forgot-password.php', []],
        ];
    }

    public function testAbuseReportIsSentToTheOwner(): void
    {
        $id = $this->loggedInUser('bob')->upload()->json('file_id');

        self::assertStringContainsString('msg=report_sent', $this->report($id));

        [$mail] = $this->app->mails();
        self::assertStringContainsString($id, $mail);
        self::assertStringContainsString('someone@example.com', $mail);
        self::assertStringContainsString('illegal', $mail);
        self::assertStringContainsString('Bad &lt;b&gt;file&lt;/b&gt;', $mail);
    }

    public function testUnexpectedReportIsHandled(): void
    {
        $id = $this->loggedInUser('bob')->upload()->json('file_id');

        $this->report($id, ['fileabusenote' => ['x'], 'abusetype' => '<b>x</b>']);
        $this->report($id, ['fileabusenote' => str_repeat('a', 6000)]);

        self::assertStringNotContainsString('<b>x', $this->app->mails()[0]);
        self::assertSame(5000, strlen(preg_replace('/.*<td>(a+)<\/td>.*/s', '$1', $this->app->mails()[1])));
    }

    public function testReportOfABotIsNotSent(): void
    {
        $id = $this->loggedInUser('bob')->upload()->json('file_id');

        self::assertStringContainsString('msg=report_sent', $this->report($id, ['website' => 'https://spam.example']));
        self::assertSame([], $this->app->mails());
    }

    public function testReportsAreLimited(): void
    {
        $bob = $this->loggedInUser('bob');
        $files = array_map(fn($i) => $bob->upload("{$i}.txt", "content {$i}")->json('file_id'), range(1, 11));

        // One visitor
        $results = array_map(fn($id) => $this->report($id, ip: '192.0.2.1'), array_slice($files, 0, 6));
        self::assertCount(5, preg_grep('/msg=report_sent/', $results));
        self::assertStringContainsString('msg=too_many', $results[5]);

        // One file
        $results = array_map(fn($i) => $this->report($files[6], ip: "192.0.2.1{$i}"), range(1, 4));
        self::assertCount(3, preg_grep('/msg=report_sent/', $results));
        self::assertStringContainsString('msg=already_reported', $results[3]);
        self::assertStringContainsString('alert-info', $this->guest()->get($results[3])->body);

        // All visitors, even if every report has another address
        $this->app->query("UPDATE rate_limits SET hits = 29 WHERE id = ?", [hash('sha256', 'report_all|')]);
        self::assertStringContainsString('msg=report_sent', $this->report($files[7], ip: '192.0.2.50'));
        self::assertStringContainsString('msg=too_many', $this->report($files[8], ip: '192.0.2.51'));
        self::assertCount(9, $this->app->mails());
    }

    public function testFormsNeedRecaptchaIfItIsEnabled(): void
    {
        $id = $this->loggedInUser('bob')->upload()->json('file_id');
        $this->setting('captcha_service', 'recaptcha');
        self::assertSame('index.php', $this->guest()->login('bob')->location, 'Nobody can log in to enter the keys');

        $this->setting('recaptcha_site_key', 'site"key');
        $this->setting('recaptcha_secret_key', 'secret');

        foreach (['login.php', 'signup.php', 'resend-activation.php', "reportabuse.php?file_id={$id}"] as $page) {
            $body = $this->guest()->get($page)->body;
            self::assertStringContainsString('data-key="site&quot;key"', $body, $page);
            self::assertStringContainsString('js/recaptcha.js?v=', $body, $page);
        }

        self::assertStringContainsString('msg=captcha', $this->report($id));
        self::assertStringContainsString('alert-danger', $this->resend('bob@example.com')->body);
        self::assertStringContainsString('alert-danger', $this->signUp('eve')->body);
        self::assertStringContainsString('alert-danger', $this->guest()->login('bob')->body);
        self::assertSame([], $this->app->mails());
    }
}
