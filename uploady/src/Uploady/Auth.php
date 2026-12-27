<?php

namespace Uploady;

/**
 * Class to Handle User Auth
 *
 * @package Uploady
 * @version 3.0.x
 * @author fariscode <farisksa79@gmail.com>
 * @license MIT
 * @link https://github.com/farisc0de/Uploady
 */
class Auth
{
    /**
     * Wrong current passwords in 15 minutes
     */
    private const CONFIRM_ATTEMPTS = 10;

    /**
     * Failed attempts allowed before the account is locked
     */
    private const MAX_FAILED_LOGIN = 5;

    /**
     * How long the account stays locked in minutes
     */
    private const LOCKOUT_MINUTES = 15;

    /**
     * Database Connection
     *
     * @var Database
     */
    private $db;


    /**
     * User connection
     *
     * @var User
     */
    private $user;

    /**
     * Utils Connection
     *
     * @var Utils
     */
    private $utils;

    /**
     * Auth class constructor
     *
     * @param object $database
     *  An object from the Database class
     * @param object $utils
     *  An object from the Utils class
     * @return void
     */
    public function __construct($database, $utils, $user)
    {
        $this->db = $database;

        $this->utils = $utils;

        $this->user = $user;
    }

    /**
     * Generate a signed token used to skip 2FA on a trusted device
     *
     * The signing key includes the 2FA secret and the password hash, so changing
     * either one revokes every trusted device of the user. The same happens if the user
     * ends all other sessions.
     *
     * @param object $user
     *  The user row
     * @param int $expires
     *  The timestamp when the token expires
     * @return string
     *  Returns the token to store on the device
     */
    public function generateTrustedDeviceToken($user, $expires)
    {
        return $expires . "." . hash_hmac(
            "sha256",
            "{$user->user_id}|{$expires}",
            $user->otp_secret . $user->password . (($user->session_version ?? 0) ?: '')
        );
    }

    /**
     * Check a password
     *
     * @param string $password
     *  The password that was entered
     * @param string $hash
     *  The hash in the database
     * @return bool
     */
    private function isPassword($password, $hash): bool
    {
        // Most forms sanitize the password before it is hashed, but the reset form
        // does not. They differ if the password contains characters like & or <
        return \password_verify((string) $this->utils->sanitize($password), $hash) || \password_verify($password, $hash);
    }

    /**
     * Ask for the current password before an important change
     *
     * Somebody with a stolen session must not be able to take over the account.
     *
     * @param object $account
     *  The account that is logged in
     * @param mixed $password
     *  The password that was entered
     * @return string|null
     *  Return the name of the error message, or null if the password is correct
     */
    public function confirmPassword($account, $password): ?string
    {
        $limiter = new RateLimiter($this->db);
        $visitor = $account->id . '|' . (new DataCollection())->collectIP();

        if (
            $limiter->isReached('confirm_visitor', $visitor, self::CONFIRM_ATTEMPTS) ||
            $limiter->isReached('confirm_account', $account->id, self::CONFIRM_ATTEMPTS * 5)
        ) {
            return 'too_many_passwords';
        }

        if (is_string($password) && $this->isPassword($password, $account->password)) {
            return null;
        }

        $limiter->allow('confirm_visitor', $visitor, self::CONFIRM_ATTEMPTS, 900);
        $limiter->allow('confirm_account', $account->id, self::CONFIRM_ATTEMPTS * 5);

        $log = new ActivityLog($this->db);
        $log->add('account_password_wrong', $account);

        return 'wrong_password';
    }

    /**
     * Check login information with brute force protection
     *
     * @param mixed $username
     *  A username used for authentication
     * @param mixed $password
     *  A password used for authentication
     * @return int
     *  A status code used to validate the user
     */
    public function newLogin($username, $password)
    {
        // The lockout window is compared by the database, because last_login is
        // written with its clock and its timezone can differ from PHP's.
        $this->db->prepare(sprintf(
            'SELECT *, (last_login > now() - INTERVAL %d MINUTE) AS in_lockout_window
             FROM users WHERE username = (:user) ORDER BY id LIMIT 1;',
            self::LOCKOUT_MINUTES
        ));

        $this->db->bind(':user', $username, \PDO::PARAM_STR);

        $this->db->execute();

        $row = $this->db->single();

        if (!$row) {
            sleep(random_int(2, 4));
            return 401; // Invalid credentials
        }

        if ($row->failed_login >= self::MAX_FAILED_LOGIN && $row->in_lockout_window) {
            return 403;
        }

        if ($row->is_active == 0) {
            return 405;
        }

        if ($this->isPassword($password, $row->password)) {
            // With 2FA the login is not complete yet. Resetting the counter here
            // would allow unlimited code guesses by logging in again.
            if (!$row->otp_status) {
                $this->resetFailedLogin($row->id);
            }

            return 200;
        } else {
            sleep(random_int(2, 4));

            $this->db->prepare(
                'UPDATE users SET failed_login = (failed_login + 1), last_login = now() WHERE id = :id;'
            );

            $this->db->bind(':id', $row->id, \PDO::PARAM_INT);

            $this->db->execute();

            return 401;
        }
    }

    /**
     * Count a 2FA attempt before the code is checked
     *
     * This is a single query so parallel requests can't exceed the limit.
     *
     * @param int $id
     *  The id of the user row
     * @return bool
     *  Return false if the account is locked, true if the code can be checked
     */
    public function registerTwoFAAttempt($id)
    {
        $this->db->prepare(sprintf(
            'UPDATE users SET
             failed_login = IF(last_login > now() - INTERVAL %1$d MINUTE, failed_login + 1, 1),
             last_login = now()
             WHERE id = :id
             AND (failed_login < %2$d OR last_login <= now() - INTERVAL %1$d MINUTE);',
            self::LOCKOUT_MINUTES,
            self::MAX_FAILED_LOGIN
        ));

        $this->db->bind(':id', $id, \PDO::PARAM_INT);

        $this->db->execute();

        return $this->db->rowCount() === 1;
    }

    /**
     * Reset the failed attempts after a complete login
     *
     * @param int $id
     *  The id of the user row
     * @return void
     */
    public function resetFailedLogin($id)
    {
        $this->db->prepare('UPDATE users SET failed_login = 0, last_login = now() WHERE id = :id;');

        $this->db->bind(':id', $id, \PDO::PARAM_INT);

        $this->db->execute();
    }

    /**
     * Authenticate the user using the API key
     *
     * @return boolean
     */
    public function authenticateApiKey(): bool
    {
        if (empty($_SERVER['HTTP_X_API_KEY'])) {
            http_response_code(400);
            echo json_encode(["message" => "Missing API key"]);
            return false;
        }

        $api_key = $_SERVER['HTTP_X_API_KEY'];

        $user = $this->user->getByApiKey($api_key);

        if ($user == false) {
            http_response_code(401);
            echo json_encode(["message" => "Invalid API key"]);
            return false;
        }

        $_SESSION['user_id'] = $user->user_id;
        $_SESSION['user_role'] = $user->role;

        return true;
    }

    /**
     * Check if the device token was issued for the user and is still valid
     *
     * @param object $user
     *  The user row
     * @param mixed $token
     *  The token stored on the device
     * @return bool
     *  Return true if the token is correct false otherwise
     */
    public function checkTrustedDeviceToken($user, $token)
    {
        if (!is_string($token) || empty($user->otp_secret)) {
            return false;
        }

        // Casting the whole token would read a hash like 5e3 as an exponent
        $expires = (int) strstr($token, ".", true);

        return $expires > time() &&
            hash_equals($this->generateTrustedDeviceToken($user, $expires), $token);
    }

    /**
     * Check CSRF token of the user to authenticate requests
     *
     * @param string $user_token
     *  The user token from the hidden form field
     * @param string $session_token
     *  The CSRF token from the session
     * @return bool
     *  Returns true if the tokens are equal otherwise false
     */
    public function checkToken($user_token, $session_token)
    {
        if (!is_string($user_token) || !is_string($session_token)) {
            return false;
        }

        return hash_equals($session_token, $user_token);
    }

    /**
     * Generate a new CSRF Token when needed
     *
     * @return void
     */
    public function generateSessionToken($distroyToken = false)
    {
        if ($distroyToken == true) {
            $this->destroySessionToken();
        }

        $_SESSION['csrf'] = hash("sha256", uniqid() . $_SESSION['current_ip'] . session_id());
    }

    /**
     * Delete the old CSRF token when needed
     *
     * @return void
     */
    public function destroySessionToken()
    {
        unset($_SESSION['csrf']);
    }
}
