<?php

namespace Uploady;

/**
 * Protect forms with reCAPTCHA if it is enabled in the settings
 *
 * @package Uploady
 * @version 3.0.x
 * @author fariscode <farisksa79@gmail.com>
 * @license MIT
 * @link https://github.com/farisc0de/Uploady
 */
class Recaptcha
{
    /**
     * reCAPTCHA class constructor
     *
     * @param \Uploady\Settings $settings
     *  An object from the Settings class
     * @param string $action
     *  The name of the form
     * @return void
     */
    public function __construct(private $settings, private $action)
    {
    }

    /**
     * Check if reCAPTCHA is enabled
     *
     * It can't work without the keys. If it was used anyway, nobody could log in to
     * enter them.
     *
     * @return bool
     */
    public function isEnabled(): bool
    {
        return $this->settings->getSettingValue('recaptcha_status') == true
            && $this->settings->getSettingValue('recaptcha_site_key')
            && $this->settings->getSettingValue('recaptcha_secret_key');
    }

    /**
     * Get the hidden input for the form
     *
     * @return string
     *  Return the HTML code. js/recaptcha.js fills the input when the form is sent
     */
    public function input(): string
    {
        return sprintf(
            '<input type="hidden" name="recaptcha_response" id="recaptchaResponse" data-key="%s" data-action="%s">',
            htmlspecialchars($this->settings->getSettingValue('recaptcha_site_key'), ENT_QUOTES, 'UTF-8'),
            $this->action
        );
    }

    /**
     * Check the response of the form
     *
     * @return bool
     *  Return true if the visitor is human or if reCAPTCHA is disabled
     */
    public function verify(): bool
    {
        if (!$this->isEnabled()) {
            return true;
        }

        $response = $_POST['recaptcha_response'] ?? '';

        return (new \ReCaptcha\ReCaptcha($this->settings->getSettingValue('recaptcha_secret_key')))
            ->setChallengeTimeout(60)
            ->setExpectedAction($this->action)
            ->setScoreThreshold(0.5)
            ->verify(is_string($response) ? $response : '', $_SERVER['REMOTE_ADDR'])
            ->isSuccess();
    }
}
