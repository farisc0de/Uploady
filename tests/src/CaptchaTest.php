<?php

namespace Uploady\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use Uploady\Captcha;
use Uploady\Tests\Support\TestCase;

/**
 * Google reCAPTCHA and Cloudflare Turnstile. The answers of the services are not real
 */
final class CaptchaTest extends TestCase
{
    private const KEYS = [
        'recaptcha_site_key' => 'g-site', 'recaptcha_secret_key' => 'g-secret',
        'turnstile_site_key' => 't-site', 'turnstile_secret_key' => 't-secret',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        require_once $this->app->path('vendor/autoload.php');
        $this->guest()->get('login.php');
    }

    protected function tearDown(): void
    {
        $_POST = [];

        foreach (array_keys(self::KEYS) as $key) {
            $this->setting($key, '');
        }

        $this->setting('captcha_service', 'off');

        parent::tearDown();
    }

    #[DataProvider('answers')]
    public function testAnswersOfTheServices(bool $expected, string $service, array|string|null $answer, mixed $response = 'token'): void
    {
        $name = $service === 'turnstile' ? 'cf-turnstile-response' : 'recaptcha_response';
        $_POST = [$name => $response];
        $sent = [];
        $captcha = new Captcha(['captcha_service' => $service] + self::KEYS, 'login_form', function ($url, $fields) use ($answer, &$sent) {
            $sent = [$url, $fields['secret'], $fields['response']];

            return is_array($answer) ? json_encode($answer) : (string) $answer;
        });

        self::assertSame($expected, $captcha->verify());

        if ($expected) {
            self::assertSame($service === 'turnstile'
                ? ['https://challenges.cloudflare.com/turnstile/v0/siteverify', 't-secret', 'token']
                : ['https://www.google.com/recaptcha/api/siteverify', 'g-secret', 'token'], $sent);
        }
    }

    public static function answers(): array
    {
        $yes = ['success' => true, 'action' => 'login_form'];

        return [
            'turnstile' => [true, 'turnstile', $yes],
            'turnstile with a key for tests' => [true, 'turnstile', ['success' => true]],
            'turnstile of another form' => [false, 'turnstile', ['success' => true, 'action' => 'report_abuse']],
            'turnstile without a form' => [false, 'turnstile', ['success' => true, 'action' => '']],
            'turnstile says no' => [false, 'turnstile', ['success' => false, 'error-codes' => ['timeout-or-duplicate']]],
            'recaptcha' => [true, 'recaptcha', $yes + ['score' => 0.5]],
            'recaptcha with a low score' => [false, 'recaptcha', $yes + ['score' => 0.4]],
            'recaptcha without a score' => [false, 'recaptcha', $yes],
            'recaptcha of another form' => [false, 'recaptcha', ['success' => true, 'action' => 'x', 'score' => 0.9]],
            'recaptcha without a form' => [false, 'recaptcha', ['success' => true, 'score' => 0.9]],
            'no answer' => [false, 'turnstile', null],
            'strange answer' => [false, 'turnstile', '"yes"'],
            'text instead of true' => [false, 'turnstile', ['success' => 'true', 'action' => 'login_form']],
            'no response' => [false, 'turnstile', $yes, ''],
            'list as response' => [false, 'turnstile', $yes, ['token']],
        ];
    }

    public function testFormsShowTheSelectedService(): void
    {
        foreach (self::KEYS as $key => $value) {
            $this->setting($key, $value);
        }

        $id = $this->loggedInUser('bob')->upload()->json('file_id');
        $services = ['off' => [false, false], 'turnstile' => [true, false], 'recaptcha' => [false, true]];

        foreach ($services as $service => [$has_turnstile, $has_recaptcha]) {
            $this->setting('captcha_service', $service);

            foreach (['login.php', 'signup.php', 'resend-activation.php', "reportabuse.php?file_id={$id}"] as $page) {
                $body = $this->guest()->get("{$page}" . (str_contains($page, '?') ? '&' : '?') . 'lang=ar&theme=dark')->body;
                self::assertSame($has_turnstile, str_contains($body, 'challenges.cloudflare.com/turnstile/v0/api.js'), "{$service} {$page}");
                self::assertSame($has_turnstile, str_contains($body, 'data-sitekey="t-site"') && str_contains($body, 'data-language="ar" data-theme="dark"'), "{$service} {$page}");
                self::assertSame($has_recaptcha, str_contains($body, 'google.com/recaptcha/api.js?render=g-site'), "{$service} {$page}");
                self::assertStringNotContainsString('-secret', $body);
            }

            self::assertStringNotContainsString('cloudflare.com', $this->guest()->get("download.php?file_id={$id}")->body);
        }
    }

    public function testLoginDoesNotTellIfThePasswordIsCorrect(): void
    {
        $this->createUser('bob');
        $this->setting('turnstile_site_key', 'site');
        $this->setting('turnstile_secret_key', 'secret');
        $this->setting('captcha_service', 'turnstile');

        foreach (['correct' => \Uploady\Tests\Support\App::PASSWORD, 'wrong' => 'wrong'] as $name => $password) {
            $body = $this->guest()->login('bob', $password)->body;
            self::assertStringContainsString('not a bot has failed', $body, $name);
        }

        self::assertSame(0, (int) $this->user('bob', 'failed_login'), 'Bots can not lock the account');
    }

    public function testWrongKeysAreNotSaved(): void
    {
        $off = ['captcha_service' => 'off'] + self::KEYS;
        $on = ['captcha_service' => 'turnstile'] + self::KEYS;
        $answer = fn($codes) => fn() => json_encode(['success' => false, 'error-codes' => $codes]);
        $offline = fn() => false;

        self::assertTrue(Captcha::canUse($on, $off, $answer(['invalid-input-response'])));
        self::assertFalse(Captcha::canUse($on, $off, $answer(['invalid-input-secret'])));
        self::assertFalse(Captcha::canUse($on, $off, $offline), 'Every login would fail');
        self::assertFalse(Captcha::canUse(['turnstile_site_key' => ''] + $on, $off, $answer([])));
        self::assertFalse(Captcha::canUse(['turnstile_secret_key' => 'new'] + $on, $on, $answer(['invalid-input-secret'])));
        self::assertTrue(Captcha::canUse($on, $on, $offline), 'Other settings can be saved');
        self::assertTrue(Captcha::canUse($off, $on, $offline));

        $admin = $this->admin();
        $save = fn($fields) => $admin->submit('admin/settings/actions/edit.php', $fields, 'admin/settings/view.php')->location;
        self::assertStringContainsString('msg=captcha_keys', $save(['captcha_service' => 'turnstile', 'turnstile_site_key' => '', 'turnstile_secret_key' => '']));
        self::assertStringContainsString('msg=settings_updated', $save(['captcha_service' => 'off', 'turnstile_site_key' => 'a&b', 'turnstile_secret_key' => 'hush<1>']));
        self::assertSame('hush<1>', $this->app->value("SELECT setting_value FROM settings WHERE setting_key = 'turnstile_secret_key'"));
        self::assertStringNotContainsString('hush', json_encode($this->app->query('SELECT changes FROM activity_log')));
        self::assertStringContainsString('value="a&amp;b"', $admin->get('admin/settings/view.php')->body);
    }

    public function testUpdateKeepsTheOldChoice(): void
    {
        foreach (['1' => 'recaptcha', '0' => 'off'] as $status => $expected) {
            self::assertSame($expected, Captcha::getService(['recaptcha_status' => (string) $status]), 'Before the upgrade');
            $this->setting('recaptcha_status', (string) $status);
            $this->app->query("DELETE FROM settings WHERE setting_key IN ('captcha_service', 'turnstile_site_key', 'turnstile_secret_key')");
            $this->app->query("UPDATE settings SET setting_value = '19' WHERE setting_key = 'db_version'");
            $this->guest()->get('login.php');
            self::assertSame($expected, $this->app->value("SELECT setting_value FROM settings WHERE setting_key = 'captcha_service'"));
        }

        self::assertSame('off', Captcha::getService(['captcha_service' => 'x', 'recaptcha_status' => '1']));
    }
}
