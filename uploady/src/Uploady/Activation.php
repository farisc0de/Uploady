<?php

namespace Uploady;

/**
 * Send the emails that activate new accounts
 *
 * @package Uploady
 * @version 3.0.x
 * @author fariscode <farisksa79@gmail.com>
 * @license MIT
 * @link https://github.com/farisc0de/Uploady
 */
class Activation
{
    /**
     * Activation class constructor
     *
     * @param \Uploady\Database $db
     *  An object from the Database class
     * @param \Uploady\User $user
     *  An object from the User class
     * @param \Uploady\Utils $utils
     *  An object from the Utils class
     * @param \Uploady\Template $tpl
     *  An object from the Template class
     * @param string $subject
     *  The subject of the email
     * @return void
     */
    public function __construct(
        private $db,
        private $user,
        private $utils,
        private $tpl,
        private $subject
    ) {
    }

    /**
     * Send the activation link
     *
     * @param string $username
     *  The username of the new account
     * @param string $email
     *  The email address of the new account
     * @param string $token
     *  The token of the link
     * @return bool
     *  Return true if the email was sent
     */
    public function sendEmail($username, $email, $token): bool
    {
        return (new Mailer($this->db))->sendMessage(
            $email,
            $this->subject,
            $this->tpl->loadTemplate('activation_email', [
                'username' => $username,
                'activation_url' => $this->utils->siteUrl("/activate.php?token={$token}")
            ])
        );
    }

    /**
     * Send a new link to an account that was never activated
     *
     * The result is not returned, because the page must not reveal which email
     * addresses have an account.
     *
     * @param string $email
     *  The email address of the account
     * @return void
     */
    public function resend($email): void
    {
        $account = filter_var($email, FILTER_VALIDATE_EMAIL) ? $this->user->get($email) : false;

        // An account that was deactivated by an admin has no activation hash
        if (!$account || $account->is_active || !$account->activation_hash) {
            return;
        }

        if (!(new RateLimiter($this->db))->allow('activation_account', $account->id, 3)) {
            return;
        }

        $token = bin2hex(random_bytes(16));

        // The old link still works if the new email can't be sent
        if ($this->sendEmail($account->username, $account->email, $token)) {
            $this->user->update($account->id, ['activation_hash' => hash("sha256", $token)]);
        }
    }
}
