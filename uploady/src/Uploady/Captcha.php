<?php

namespace Uploady;

/**
 * Protect forms against bots with Google reCAPTCHA or Cloudflare Turnstile
 *
 * @package Uploady
 * @version 3.0.x
 * @author fariscode <farisksa79@gmail.com>
 * @license MIT
 * @link https://github.com/farisc0de/Uploady
 */
class Captcha
{
    public const SERVICES = ['recaptcha' => 'Google reCAPTCHA', 'turnstile' => 'Cloudflare Turnstile'];

    /**
     * The addresses that check a response
     */
    private const VERIFY_URLS = [
        'recaptcha' => 'https://www.google.com/recaptcha/api/siteverify',
        'turnstile' => 'https://challenges.cloudflare.com/turnstile/v0/siteverify',
    ];

    /**
     * reCAPTCHA gives points from 0 (bot) to 1 (human)
     */
    private const MIN_SCORE = 0.5;

    /**
     * The selected service, or off
     *
     * @var string
     */
    private string $service;

    /**
     * Captcha class constructor
     *
     * @param array $settings
     *  The website settings
     * @param string $action
     *  The name of the form
     * @param \Closure|null $request
     *  A function for tests that gets the address and the fields, and returns the answer
     * @return void
     */
    public function __construct(private array $settings, private string $action, private ?\Closure $request = null)
    {
        $this->service = self::getService($settings);
    }

    /**
     * Get the service that is selected in the settings
     *
     * @param array $settings
     *  The website settings
     * @return string
     *  Return one of the services, or off
     */
    public static function getService(array $settings): string
    {
        // The setting is missing if the database could not be upgraded
        $service = $settings['captcha_service'] ?? (($settings['recaptcha_status'] ?? 0) == 1 ? 'recaptcha' : 'off');

        return isset(self::SERVICES[$service]) ? $service : 'off';
    }

    /**
     * Check if new settings can be saved
     *
     * With wrong keys, nobody could log in to correct them.
     *
     * @param array $settings
     *  All settings, with the new values
     * @param array $old_settings
     *  The settings before
     * @param \Closure|null $request
     *  A function for tests
     * @return bool
     *  Return false if a key is missing or wrong, or if the server can't reach the service
     */
    public static function canUse(array $settings, array $old_settings, ?\Closure $request = null): bool
    {
        $captcha = new self($settings, '', $request);
        $service = $captcha->service;

        if ($service === 'off') {
            return true;
        }

        $keys = fn($values) => [self::getService($values), $values["{$service}_site_key"] ?? '', $values["{$service}_secret_key"] ?? ''];

        // Other settings can still be saved if the service is not available for a moment
        if ($keys($settings) === $keys($old_settings)) {
            return true;
        }

        if (!$captcha->isEnabled()) {
            return false;
        }

        // The response is never valid, but the service also tells if the key is wrong
        $answer = $captcha->ask('test');

        return $answer !== null && !array_intersect($answer['error-codes'] ?? [], ['invalid-input-secret', 'missing-input-secret']);
    }

    /**
     * Check if the forms are protected
     *
     * It can't work without the keys. If it was used anyway, nobody could log in to
     * enter them.
     *
     * @return bool
     */
    public function isEnabled(): bool
    {
        return $this->service !== 'off' && $this->getKey('site') !== '' && $this->getKey('secret') !== '';
    }

    /**
     * Get the fields for the form
     *
     * @param string $language
     *  The code of the language
     * @param string $theme
     *  light or dark
     * @return string
     *  Return the HTML code. The scripts of the service fill in the response
     */
    public function input($language, $theme): string
    {
        $values = array_map(
            fn($value) => htmlspecialchars($value, ENT_QUOTES, 'UTF-8'),
            [$this->getKey('site'), $this->action, $language, $theme]
        );

        return vsprintf(
            $this->service === 'turnstile'
                ? '<div class="captcha cf-turnstile" data-turnstile data-sitekey="%s" data-action="%s" data-language="%s" data-theme="%s" data-size="flexible" data-callback="turnstileDone" data-error-callback="turnstileFailed"></div>'
                : '<input type="hidden" name="recaptcha_response" id="recaptchaResponse" data-key="%s" data-action="%s">',
            $values
        );
    }

    /**
     * Get the scripts for the page
     *
     * @return array
     *  Return the path of the own script, the address of the script of the service. They are
     *  in the order in which the page needs them
     */
    public function getScripts(): array
    {
        return $this->service === 'turnstile'
            ? ['js/turnstile.js', 'https://challenges.cloudflare.com/turnstile/v0/api.js']
            : ['https://www.google.com/recaptcha/api.js?render=' . urlencode($this->getKey('site')), 'js/recaptcha.js'];
    }

    /**
     * Check if the service only has a text on the page and no visible field
     *
     * @return bool
     */
    public function isInvisible(): bool
    {
        return $this->service === 'recaptcha';
    }

    /**
     * Check the response of the form
     *
     * @return bool
     *  Return true if the visitor is human or if the forms are not protected
     */
    public function verify(): bool
    {
        if (!$this->isEnabled()) {
            return true;
        }

        $response = $_POST[$this->service === 'turnstile' ? 'cf-turnstile-response' : 'recaptcha_response'] ?? '';

        if (!is_string($response) || $response === '') {
            return false;
        }

        $answer = $this->ask($response);

        if (($answer['success'] ?? false) !== true) {
            return false;
        }

        // The keys for tests have no action
        $is_same_form = ($answer['action'] ?? ($this->service === 'turnstile' ? $this->action : '')) === $this->action;

        return $is_same_form && ($this->service === 'turnstile' || ($answer['score'] ?? 0) >= self::MIN_SCORE);
    }

    /**
     * Get a key of the selected service
     *
     * @param string $type
     *  site or secret
     * @return string
     */
    private function getKey($type): string
    {
        return (string) ($this->settings["{$this->service}_{$type}_key"] ?? '');
    }

    /**
     * Send a response to the service
     *
     * @param string $response
     *  The response of the form
     * @return array|null
     *  Return the answer, or null if there was none
     */
    private function ask($response): ?array
    {
        $fields = [
            'secret' => $this->getKey('secret'),
            'response' => $response,
            'remoteip' => (new DataCollection())->collectIP(),
        ];
        $url = self::VERIFY_URLS[$this->service];
        $answer = json_decode((string) ($this->request ? ($this->request)($url, $fields) : $this->post($url, $fields)), true);

        if (!is_array($answer)) {
            error_log('Uploady could not reach ' . self::SERVICES[$this->service]);

            return null;
        }

        return $answer;
    }

    /**
     * Send a request
     *
     * @param string $url
     *  The address
     * @param array $fields
     *  The fields of the form
     * @return string|false
     */
    private function post($url, array $fields): string|false
    {
        return @file_get_contents($url, false, stream_context_create(['http' => [
            'method' => 'POST',
            'header' => 'Content-Type: application/x-www-form-urlencoded',
            'content' => http_build_query($fields),
            'timeout' => 10,
            'ignore_errors' => true,
        ]]));
    }
}
