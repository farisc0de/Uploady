<?php

namespace Uploady;

/**
 *  A Class to Handle User Data
 *
 * @package Uploady
 * @version 3.0.x
 * @author fariscode <farisksa79@gmail.com>
 * @license MIT
 * @link https://github.com/farisc0de/Uploady
 */
class User
{
    /**
     * Database Connection
     *
     * @var Database
     */
    private $db;

    /**
     * Object from Utils Class
     *
     * @var Utils
     */
    private $utils;

    /**
     * User class constructor
     *
     * @param object $database
     *  An object from the Database class
     * @return void
     */
    public function __construct($database, $utils)
    {
        $this->db = $database;

        $this->utils = $utils;
    }

    /**
     * Get all existing users from the database
     *
     * @return array|false
     */
    public function getAll()
    {
        $sql = $this->utils->escape("SELECT * FROM users;");

        $this->db->prepare($sql);

        return $this->db->execute() ? $this->db->resultset() : false;
    }

    /**
     * Get one page of the users that match the filters
     *
     * @param array $filters
     *  search, role, status, sort and order
     * @param int $limit
     *  The number of users
     * @param int $offset
     *  The number of users to skip
     * @return array
     *  Return the rows with the title of the role and the number of files
     */
    public function getFiltered(array $filters, int $limit, int $offset): array
    {
        $columns = [
            'username' => 'users.username',
            'role' => 'role_title',
            'status' => 'users.is_active',
            'files' => 'file_count',
            'storage' => 'storage',
            'newest' => 'users.id',
        ];

        $order = ($columns[$filters['sort']] ?? $columns['username']) . ($filters['order'] === 'desc' ? ' DESC' : ' ASC');

        $this->runFiltered(
            "SELECT users.*, roles.title AS role_title, roles.storage_limit,
             (SELECT COUNT(*) FROM files WHERE files.user_id = users.user_id) AS file_count,
             (SELECT COALESCE(SUM(files.size), 0) FROM files WHERE files.user_id = users.user_id) AS storage",
            $filters,
            "ORDER BY {$order}, users.id LIMIT {$limit} OFFSET {$offset}"
        );

        return $this->db->resultset();
    }

    /**
     * Get the status of an account
     *
     * @param object $account
     *  The row of the user
     * @return array
     *  Return active, pending or deactivated, and the CSS class of its color
     */
    public function getStatus($account): array
    {
        return match (true) {
            (bool) $account->is_active => ['active', 'tag-success'],
            (bool) $account->activation_hash => ['pending', 'tag-warning'],
            default => ['deactivated', ''],
        };
    }

    /**
     * Count the users that match the filters
     *
     * @param array $filters
     *  search, role and status
     * @return int
     *  Return the number of users
     */
    public function countFiltered(array $filters): int
    {
        $this->runFiltered("SELECT COUNT(*) AS total", $filters);

        return (int) $this->db->single()->total;
    }

    /**
     * Run a query for the users that match the filters
     *
     * @param string $select
     *  The start of the query
     * @param array $filters
     *  search, role and status
     * @param string $end
     *  The end of the query
     * @return void
     */
    private function runFiltered(string $select, array $filters, string $end = ''): void
    {
        $conditions = ['1 = 1'];
        $values = [];

        if ($filters['search'] !== '') {
            $conditions[] = '(users.username LIKE :username OR users.email LIKE :email)';
            $values[':username'] = $values[':email'] = '%' . addcslashes($this->utils->html($filters['search']), '%_\\') . '%';
        }

        if ($filters['role']) {
            $conditions[] = 'users.role = :role';
            $values[':role'] = (int) $filters['role'];
        }

        $statuses = [
            'active' => 'users.is_active = 1',
            'pending' => 'users.is_active = 0 AND users.activation_hash IS NOT NULL',
            'deactivated' => 'users.is_active = 0 AND users.activation_hash IS NULL',
        ];

        if (isset($statuses[$filters['status']])) {
            $conditions[] = $statuses[$filters['status']];
        }

        $this->db->prepare(
            "{$select} FROM users LEFT JOIN roles ON roles.id = users.role WHERE " . implode(' AND ', $conditions) . " {$end}"
        );

        foreach ($values as $key => $value) {
            $this->db->bind($key, $value);
        }

        $this->db->execute();
    }

    /**
     * Function to get the user information
     *
     * @param int|string $username
     *  The username you want to get his/her information
     * @return object|false
     *  An object contains the username information otherwise false
     */
    public function get($username)
    {
        $find_by = $this->findBy($username);

        $sql = sprintf(
            $this->utils->escape("SELECT * FROM users WHERE %s = %s;"),
            $find_by,
            ":" . $find_by
        );

        $this->db->prepare($sql);

        $this->db->bind(":" . $find_by, $username, \PDO::PARAM_STR);

        return $this->db->execute() ? $this->db->single() : false;
    }

    /**
     * Function to know how many users
     *
     * @return int
     *  Return the number of users
     */
    public function countAll()
    {
        $this->db->prepare("SELECT COUNT(*) AS total FROM users");
        $this->db->execute();

        return (int) $this->db->single()->total;
    }

    /**
     * Function to check if a user exists in the database
     *
     * @param string $username
     *  The username you want to check if it exists
     * @return bool
     *  Return true if the user exists otherwise return false
     */
    public function isExist($username)
    {
        $find_by = $this->findBy($username);

        $this->db->prepare(sprintf(
            $this->utils->escape("SELECT * FROM users WHERE %s = %s;"),
            $find_by,
            ":" . $find_by
        ));

        $this->db->bind(":" . $find_by, $username, \PDO::PARAM_STR);

        if ($this->db->execute()) {
            return $this->db->rowCount() > 0;
        }

        return false;
    }

    /**
     * Create a new a user when needed
     *
     * @param array $user_array
     * @return bool
     */
    public function add($user_array)
    {
        $sql = sprintf(
            "INSERT INTO users (%s) VALUES (%s)",
            implode(", ", array_keys($user_array)),
            ":" . implode(",:", array_keys($user_array))
        );

        $this->db->prepare($sql);

        foreach ($user_array as $key => $value) {
            $this->db->bind(":" . $key, $value);
        }

        return $this->db->execute();
    }

    /**
     * Update user information when needed
     *
     * @param int $id
     *  The user id you want to update it information
     * @param array $user_array
     *  The new user data that you want to change to
     * @return bool
     *  Return true if user data is updated
     */
    public function update($id, $user_array)
    {
        unset($user_array['api_key']);

        $array_keys = array_keys($user_array);

        $upate_user_syntax = "UPDATE users SET %s WHERE id = :id;";

        $sql_values = "";

        foreach ($array_keys as $key) {
            $sql_values .= $key . "=" . ":" . $key . ",";
        }

        $sql_values = rtrim($sql_values, ",");

        $this->db->prepare(sprintf(
            $upate_user_syntax,
            $sql_values
        ));

        foreach ($user_array as $key => $value) {
            $this->db->bind(":" . $key, $value, $value === null ? \PDO::PARAM_NULL : \PDO::PARAM_STR);
        }

        $this->db->bind(":id", $id, \PDO::PARAM_INT);

        $is_updated = $this->db->execute();

        // A new password ends all sessions, but not the one that changed it
        $this->renewSession((int) $id);

        return $is_updated;
    }

    /**
     * Delete the username from the database when needed
     *
     * @param string $username
     *  The username you want to delete from the database
     * @return bool
     *  Return true if the username is deleted otherwise false
     */
    public function delete($username)
    {
        $sql = sprintf("DELETE FROM users WHERE %s = :find_by", $this->findBy($username));

        $this->db->prepare($sql);

        $this->db->bind(":find_by", $username);

        return $this->db->execute();
    }

    /**
     * Get a username using the user_id
     *
     * @param string $user_id
     *  The user_id generated from the UploadHandler
     * @return string
     *  Return the username from the database
     */
    public function getByUserId($user_id)
    {
        $sql = "SELECT username FROM users WHERE user_id = :user_id";

        $this->db->prepare($sql);

        $this->db->bind(':user_id', trim($user_id), \PDO::PARAM_STR);

        if ($this->db->execute()) {
            $obj =  $this->db->single();
            return ($obj != false) ? $obj->username : $user_id;
        }

        return "";
    }

    /**
     * Activate the user account
     *
     * @param mixed $token
     *  The token generated from the email
     * @return bool|void
     *  Return true if the user is activated otherwise false
     * @throws \PDOException
     *  Throw PDOException if the query fails
     */
    public function activate($token)
    {
        $sql = 'SELECT * FROM users WHERE activation_hash = :hash';

        $hash = hash("sha256", $token);

        $this->db->prepare($sql);

        $this->db->bind(':hash', $hash, \PDO::PARAM_STR);

        if ($this->db->execute()) {
            $obj = $this->db->single();

            if ($obj != false) {
                $sql = "UPDATE users SET is_active = :bool, activation_hash = :hash WHERE activation_hash = :old";

                $this->db->prepare($sql);

                $this->db->bind(':bool', 1, \PDO::PARAM_INT);
                $this->db->bind(":hash", null, \PDO::PARAM_NULL);
                $this->db->bind(":old", $hash, \PDO::PARAM_STR);

                if ($this->db->execute()) {
                    return true;
                }
            }

            return false;
        }
    }

    /**
     * Find a user using diffrent search values
     *
     * @param string $username
     * @return string
     */
    private function findBy($username)
    {
        $find_by = "";

        if (filter_var($username, FILTER_VALIDATE_EMAIL)) {
            $find_by = "email";
        } elseif (is_int($username)) {
            $find_by = "id";
        } else {
            $find_by = "username";
        }

        return $find_by;
    }

    /**
     * Get the user information using the api key
     *
     * @param string $key
     *  The api key you want to get the user information
     * @return object|false
     *  Return the user information otherwise false
     */
    public function getByApiKey(string $key)
    {
        $this->db->prepare("SELECT * FROM users WHERE api_key = :api_key");

        $this->db->bind(":api_key", $key, \PDO::PARAM_STR);

        $this->db->execute();

        $users = $this->db->resultset();

        // A key that is shared by several users does not identify any of them
        return count($users) === 1 && $users[0]->is_active ? $users[0] : false;
    }

    /**
     * Check if the user has enabled the two factor authentication
     * @param mixed $username
     *  The username you want to check if the two factor authentication is enabled
     * @return int
     *  Return 1 if the two factor authentication is enabled otherwise 0
     * @throws \PDOException
     *  Throw PDOException if the query fails
     */
    public function isTwoFAEnabled($username)
    {
        $data = $this->get($username);
        return (int) $data->otp_status;
    }

    /**
     * Regenrate the session id and set the OTP session to true
     *
     * @return void
     *  Redirect the user to the index page
     */
    public function regenerateSession($page = '/index.php')
    {
        session_regenerate_id();
        $_SESSION['OTP'] = true;
        $this->utils->redirect($this->utils->siteUrl($page));
    }

    /**
     * Get the account that logged in to the current session
     *
     * The account is found by its id. A username can't be trusted for this,
     * because get() treats a username that looks like an email as an email.
     *
     * @return object|false
     *  Return the user row, or false if the account can't be used anymore
     */
    public function getSessionAccount()
    {
        $account = isset($_SESSION['account_id']) ? $this->get((int) $_SESSION['account_id']) : false;

        if (!$account || !$account->is_active) {
            return false;
        }

        // Sessions from before v4.1.2 have no key
        if (!isset($_SESSION['login_key'])) {
            $this->bindSession($account);
        }

        return hash_equals($this->loginKey($account), $_SESSION['login_key']) ? $account : false;
    }

    /**
     * Connect this session with the password and the 2FA secret of the account
     *
     * If one of them changes later, the session ends.
     *
     * @param object $account
     *  The row of the user
     * @return void
     */
    public function bindSession($account): void
    {
        $_SESSION['login_key'] = $this->loginKey($account);
    }

    /**
     * End all sessions of an account and forget its trusted devices
     *
     * The session of this visitor stays if it belongs to the account.
     *
     * @param int $id
     *  The id of the account
     * @return bool
     *  Return false if the database could not be upgraded
     */
    public function endOtherSessions(int $id): bool
    {
        try {
            $this->db->prepare("UPDATE users SET session_version = session_version + 1 WHERE id = :id");
            $this->db->bind(":id", $id, \PDO::PARAM_INT);
            $this->db->execute();
        } catch (\PDOException $e) {
            error_log("Uploady could not end the sessions of a user: " . $e->getMessage());

            return false;
        }

        $this->renewSession($id);

        return true;
    }

    /**
     * Keep the session of this visitor after the account changed
     *
     * It gets a new id, because a stolen cookie has the same one.
     *
     * @param int $id
     *  The id of the account that changed
     * @return void
     */
    private function renewSession(int $id): void
    {
        $account = ($_SESSION['account_id'] ?? null) == $id ? $this->get($id) : false;

        if ($account && $this->loginKey($account) !== ($_SESSION['login_key'] ?? null)) {
            session_regenerate_id(true);
            $this->bindSession($account);
        }
    }

    /**
     * Get the key that a session needs to be valid
     *
     * @param object $account
     *  The row of the user
     * @return string
     */
    private function loginKey($account): string
    {
        return hash('sha256', implode('|', [$account->password, $account->otp_secret, $account->session_version ?? 0]));
    }

    /**
     * Get a user by the username only
     *
     * @param string $username
     *  The username
     * @return object|false
     *  Return the user row or false if it does not exist
     */
    public function getByUsername($username)
    {
        $this->db->prepare("SELECT * FROM users WHERE username = :username ORDER BY id LIMIT 1");

        $this->db->bind(":username", $username, \PDO::PARAM_STR);

        return $this->db->execute() ? $this->db->single() : false;
    }

    /**
     * Check the username and the email of a new or an edited account
     *
     * @param string $username
     *  The sanitized username
     * @param string $email
     *  The sanitized email
     * @param object|null $current
     *  The user row when an existing account is edited
     * @return string|null
     *  Return an error code or null if both can be used
     */
    public function validateAccount($username, $email, $current = null)
    {
        // An @ is not allowed because the username would be treated as an email
        if (
            (!$current || $username !== $current->username) &&
            !preg_match('/^[^@]{1,25}$/u', (string) $username)
        ) {
            return "invalid_username";
        }

        if (
            (!$current || $email !== $current->email) &&
            (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 225)
        ) {
            return "invalid_email";
        }

        $this->db->prepare(
            "SELECT id FROM users WHERE id <> :id AND
             (username IN (:username, :email) OR email IN (:email2, :username2)) LIMIT 1"
        );

        $this->db->bind(":id", $current->id ?? 0, \PDO::PARAM_INT);
        $this->db->bind(":username", $username, \PDO::PARAM_STR);
        $this->db->bind(":email", $email, \PDO::PARAM_STR);
        $this->db->bind(":email2", $email, \PDO::PARAM_STR);
        $this->db->bind(":username2", $username, \PDO::PARAM_STR);

        $this->db->execute();

        return $this->db->single() ? "already_exists" : null;
    }

    /**
     * Give the user a new API key if another user has the same one
     *
     * Accounts created in the admin panel used to share the default key.
     *
     * @param object $account
     *  The user row
     * @return void
     */
    public function replaceSharedApiKey($account)
    {
        $this->db->prepare("SELECT id FROM users WHERE api_key = :api_key AND id <> :id LIMIT 1");

        $this->db->bind(":api_key", $account->api_key, \PDO::PARAM_STR);
        $this->db->bind(":id", $account->id, \PDO::PARAM_INT);

        $this->db->execute();

        if ($this->db->single()) {
            $this->replaceApiKey((int) $account->id);
        }
    }

    /**
     * Give an account a new API key. The old one stops working at once
     *
     * @param int $id
     *  The id of the account
     * @return void
     */
    public function replaceApiKey(int $id): void
    {
        $this->db->prepare("UPDATE users SET api_key = :api_key WHERE id = :id");

        $this->db->bind(":api_key", bin2hex(random_bytes(16)), \PDO::PARAM_STR);
        $this->db->bind(":id", $id, \PDO::PARAM_INT);

        $this->db->execute();
    }

    /**
     * Count the accounts that own the files of a user id
     *
     * @param string $user_id
     *  The user id
     * @return int
     *  Return the number of accounts
     */
    public function countByUserId($user_id)
    {
        $this->db->prepare("SELECT id FROM users WHERE user_id = :user_id");

        $this->db->bind(":user_id", $user_id, \PDO::PARAM_STR);

        return $this->db->execute() ? count($this->db->resultset()) : 0;
    }
}
