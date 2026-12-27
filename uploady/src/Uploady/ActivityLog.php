<?php

namespace Uploady;

/**
 * Record who did what, so admins can follow important changes
 *
 * Passwords, keys and the values of settings are never stored.
 *
 * @package Uploady
 * @version 3.0.x
 * @author fariscode <farisksa79@gmail.com>
 * @license MIT
 * @link https://github.com/farisc0de/Uploady
 */
class ActivityLog
{
    /**
     * All actions, in the groups of the filter
     */
    public const ACTIONS = [
        'logins' => ['login_success', 'login_backup_code', 'login_failed', 'login_code_failed', 'login_locked'],
        'accounts' => [
            'account_created', 'account_updated', 'account_deleted', 'account_password_reset',
            'account_2fa_enabled', 'account_2fa_disabled', 'account_api_key_replaced',
            'account_sessions_ended', 'account_password_wrong', 'account_backup_codes_created',
        ],
        'users' => ['user_created', 'user_updated', 'user_deleted', 'role_created', 'role_updated', 'role_deleted'],
        'files' => ['file_deleted', 'file_blocked', 'file_unblocked', 'comment_deleted', 'report_dismissed', 'report_reopened', 'report_deleted'],
        'settings' => ['settings_updated', 'custom_code_updated', 'custom_code_restored'],
        'content' => [
            'page_created', 'page_updated', 'page_deleted', 'translation_added', 'translation_updated',
            'translation_deleted', 'language_enabled', 'language_disabled', 'language_updated',
        ],
    ];

    /**
     * The days that can be selected in the settings. 0 keeps the entries forever
     */
    public const DAYS = [30, 90, 180, 365, 730, 0];

    private const DEFAULT_DAYS = 365;

    /**
     * Failed logins that are recorded in an hour, so nobody can fill the database
     */
    private const VISITOR_FAILURES = 30;
    private const ALL_FAILURES = 1000;

    /**
     * Activity log class constructor
     *
     * @param \Uploady\Database $db
     *  An object from the Database class
     * @return void
     */
    public function __construct(private $db)
    {
    }

    /**
     * Add an entry
     *
     * @param string $action
     *  One of the actions
     * @param object|null $account
     *  The account that did it, or null if it is not known
     * @param string $subject
     *  What was changed, for example the name of a file
     * @param array $changes
     *  More details. An entry is [field], [field, value] or [field, old value, new value]
     * @return void
     */
    public function add($action, $account, $subject = '', array $changes = []): void
    {
        try {
            $this->db->prepare(
                "INSERT INTO activity_log (action, user_id, username, subject, changes, ip_address, created_at)
                 VALUES (:action, :user_id, :username, :subject, :changes, :ip_address, :now)"
            );
            $this->db->bind(":action", $action, \PDO::PARAM_STR);
            $this->db->bind(":user_id", $account->id ?? null, isset($account->id) ? \PDO::PARAM_INT : \PDO::PARAM_NULL);
            // The name must still be known after the account was deleted
            $this->db->bind(":username", $account->username ?? '', \PDO::PARAM_STR);
            $this->db->bind(":subject", mb_substr((string) $subject, 0, 255), \PDO::PARAM_STR);
            $this->db->bind(":changes", $changes ? json_encode($changes, JSON_INVALID_UTF8_SUBSTITUTE) : null, $changes ? \PDO::PARAM_STR : \PDO::PARAM_NULL);
            $this->db->bind(":ip_address", $this->getAddress(), \PDO::PARAM_STR);
            $this->db->bind(":now", date('Y-m-d H:i:s'), \PDO::PARAM_STR);
            $this->db->execute();

            if (random_int(1, 100) === 1) {
                $this->deleteOld();
            }
        } catch (\PDOException $e) {
            // Everything must still work if the table is missing
            error_log("Uploady could not record {$action}: " . $e->getMessage());
        }
    }

    /**
     * Add an entry about a file
     *
     * @param string $action
     *  One of the actions
     * @param object $account
     *  The account that did it
     * @param object $file
     *  The row of the file
     * @return void
     */
    public function addForFile($action, $account, $file): void
    {
        $this->db->prepare("SELECT username FROM users WHERE user_id = :user_id LIMIT 1");
        $this->db->bind(":user_id", $file->user_id, \PDO::PARAM_STR);
        $this->db->execute();
        $owner = $this->db->single()->username ?? null;

        $this->add(
            $action,
            $account,
            json_decode($file->file_data)->filename ?? '',
            $owner !== null && $owner !== $account->username ? [['owner', $owner]] : []
        );
    }

    /**
     * Add an entry about a failed login
     *
     * @param string $action
     *  One of the actions
     * @param object|null|false $account
     *  The account. The entered name is not stored if there is no such account, because
     *  people sometimes enter their password there
     * @return void
     */
    public function addFailedLogin($action, $account): void
    {
        $limiter = new RateLimiter($this->db);

        if (
            $limiter->allow('log_visitor', (new DataCollection())->collectIP(), self::VISITOR_FAILURES) &&
            $limiter->allow('log_all', '', self::ALL_FAILURES)
        ) {
            $this->add($action, $account ?: null);
        }
    }

    /**
     * Compare two states of something
     *
     * @param array $old
     *  The old values
     * @param array $new
     *  The new values with the same keys
     * @param array $hidden
     *  The keys of values that are not stored
     * @return array
     *  Return the changes for the add function
     */
    public static function compare(array $old, array $new, array $hidden = []): array
    {
        $changes = [];

        foreach ($new as $key => $value) {
            $old_value = (string) ($old[$key] ?? '');

            if ($old_value !== (string) $value) {
                $changes[] = in_array($key, $hidden, true) ? [$key] : [$key, $old_value, (string) $value];
            }
        }

        return $changes;
    }

    /**
     * Count the entries that match the filters
     *
     * @param array $filters
     *  search, group and user (an id or 0)
     * @return int
     */
    public function countFiltered(array $filters): int
    {
        [$where, $values] = $this->getConditions($filters);
        $this->db->prepare("SELECT COUNT(*) AS total FROM activity_log {$where}");
        $this->bindAll($values);
        $this->db->execute();

        return (int) $this->db->single()->total;
    }

    /**
     * Get one page of the entries that match the filters
     *
     * @param array $filters
     *  search, group and user (an id or 0)
     * @param int $limit
     *  The number of entries
     * @param int $offset
     *  The number of entries to skip
     * @return array
     *  Return the rows. account_exists is null if the account was deleted
     */
    public function getFiltered(array $filters, int $limit, int $offset): array
    {
        [$where, $values] = $this->getConditions($filters);
        $this->db->prepare(
            "SELECT activity_log.*, (SELECT users.id FROM users WHERE users.id = activity_log.user_id) AS account_exists
             FROM activity_log {$where} ORDER BY activity_log.id DESC LIMIT {$limit} OFFSET {$offset}"
        );
        $this->bindAll($values);
        $this->db->execute();

        return $this->db->resultset();
    }

    /**
     * Delete the entries that are older than the setting allows
     *
     * @return void
     */
    public function deleteOld(): void
    {
        $this->db->prepare("SELECT setting_value FROM settings WHERE setting_key = 'log_days'");
        $this->db->execute();
        $days = $this->db->single()->setting_value ?? null;
        $days = in_array((string) $days, array_map('strval', self::DAYS), true) ? (int) $days : self::DEFAULT_DAYS;

        if ($days > 0) {
            $this->db->prepare("DELETE FROM activity_log WHERE created_at < :oldest");
            $this->db->bind(":oldest", date('Y-m-d H:i:s', time() - $days * 24 * 3600), \PDO::PARAM_STR);
            $this->db->execute();
        }
    }

    /**
     * Get the address of the visitor
     *
     * Visitors can send any address in the headers of a proxy, so the address of the
     * connection is stored too if it is a different one.
     *
     * @return string
     */
    private function getAddress(): string
    {
        $address = (new DataCollection())->collectIP();
        $connection = $_SERVER['REMOTE_ADDR'] ?? $address;

        return $address === $connection ? $address : "{$address} ({$connection})";
    }

    /**
     * Create the conditions of a query
     *
     * @param array $filters
     *  search, group and user
     * @return array
     *  Return the SQL code and the values
     */
    private function getConditions(array $filters): array
    {
        $conditions = [];
        $values = [];

        if ($filters['search'] !== '') {
            $columns = [];

            foreach (['username', 'subject', 'ip_address'] as $column) {
                $columns[] = "{$column} LIKE :{$column}";
                $values[":{$column}"] = '%' . addcslashes($filters['search'], '\\%_') . '%';
            }

            $conditions[] = '(' . implode(' OR ', $columns) . ')';
        }

        if (isset(self::ACTIONS[$filters['group']])) {
            $conditions[] = "action IN ('" . implode("', '", self::ACTIONS[$filters['group']]) . "')";
        }

        if ($filters['user']) {
            // Also what admins did with this account
            $conditions[] = "(user_id = :user_id OR (action IN ('user_created', 'user_updated', 'user_deleted') AND subject = :name))";
            $values[':user_id'] = $filters['user'];
            $values[':name'] = $filters['username'] ?? '';
        }

        return [$conditions ? 'WHERE ' . implode(' AND ', $conditions) : '', $values];
    }

    /**
     * Bind the values of the conditions
     *
     * @param array $values
     *  The values with the names as keys
     * @return void
     */
    private function bindAll(array $values): void
    {
        foreach ($values as $name => $value) {
            $this->db->bind($name, $value, is_int($value) ? \PDO::PARAM_INT : \PDO::PARAM_STR);
        }
    }
}
