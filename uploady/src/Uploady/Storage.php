<?php

namespace Uploady;

/**
 * Limit how much space the files of a user can use
 *
 * The limit belongs to the role. Guests can get a new identity at any time, so all
 * guests share the limit of their role.
 *
 * @package Uploady
 * @version 3.0.x
 * @author fariscode <farisksa79@gmail.com>
 * @license MIT
 * @link https://github.com/farisc0de/Uploady
 */
class Storage
{
    private const GUEST_ROLE = 2;

    /**
     * Files of people who have no account
     */
    private const GUEST_FILES = "NOT EXISTS (SELECT 1 FROM users WHERE users.user_id = files.user_id)";

    /**
     * Storage class constructor
     *
     * @param \Uploady\Database $db
     *  An object from the Database class
     * @param \Uploady\Utils $utils
     *  An object from the Utils class
     * @return void
     */
    public function __construct(private $db, private $utils)
    {
    }

    /**
     * Get the limit and the used space
     *
     * @param string $user_id
     *  The id of the owner of the files
     * @return array
     *  Return used and limit in bytes, and is_guest. The limit is 0 if there is none
     */
    public function getUsage($user_id): array
    {
        $this->db->prepare("SELECT role FROM users WHERE user_id = :user_id LIMIT 1");
        $this->db->bind(":user_id", $user_id, \PDO::PARAM_STR);
        $this->db->execute();
        $role = $this->db->single()->role ?? null;
        $is_guest = $role === null;

        try {
            $this->db->prepare("SELECT storage_limit FROM roles WHERE id = :id");
            $this->db->bind(":id", $role ?? self::GUEST_ROLE, \PDO::PARAM_INT);
            $this->db->execute();
            $limit = self::toBytes($this->db->single()->storage_limit ?? '');

            $this->db->prepare(
                "SELECT COALESCE(SUM(size), 0) AS used FROM files WHERE " . ($is_guest ? self::GUEST_FILES : "user_id = :user_id")
            );
            $is_guest || $this->db->bind(":user_id", $user_id, \PDO::PARAM_STR);
            $this->db->execute();

            return ['used' => (int) $this->db->single()->used, 'limit' => $limit, 'is_guest' => $is_guest];
        } catch (\PDOException $e) {
            // The columns are missing if the database could not be upgraded
            error_log("Uploady could not check the storage: " . $e->getMessage());

            return ['used' => 0, 'limit' => 0, 'is_guest' => $is_guest];
        }
    }

    /**
     * Get the usage with the texts for the website
     *
     * @param string $user_id
     *  The id of the owner of the files
     * @param array $lang
     *  The texts of the language
     * @return array
     *  Return free (null without a limit), percent and text
     */
    public function getSummary($user_id, array $lang): array
    {
        ['used' => $used, 'limit' => $limit] = $this->getUsage($user_id);

        return [
            'free' => $limit ? max(0, $limit - $used) : null,
            'percent' => $limit ? min(100, (int) ceil($used / $limit * 100)) : 0,
            'text' => strtr($lang['general'][$limit ? 'storage_used' : 'storage_used_unlimited'], [
                '{used}' => FileTypes::sizeText($used),
                '{limit}' => FileTypes::sizeText($limit),
            ]),
        ];
    }

    /**
     * Check if there is enough space for a file
     *
     * Expired files are deleted first if there is not.
     *
     * @param string $user_id
     *  The id of the owner of the file
     * @param int $bytes
     *  The size of the file
     * @return bool
     */
    public function hasSpace($user_id, $bytes): bool
    {
        $usage = $this->getUsage($user_id);

        if (!$usage['limit'] || $usage['used'] + $bytes <= $usage['limit']) {
            return true;
        }

        if ($this->deleteExpired($user_id, $usage['is_guest']) === 0) {
            return false;
        }

        return $this->getUsage($user_id)['used'] + $bytes <= $usage['limit'];
    }

    /**
     * Get the message for an upload that does not fit
     *
     * @param string $user_id
     *  The id of the owner of the file
     * @param array $lang
     *  The texts of the language
     * @return string
     */
    public function getError($user_id, array $lang): string
    {
        $usage = $this->getUsage($user_id);

        return $usage['is_guest']
            ? $lang['general']['storage_full_guests']
            : str_replace('{free}', FileTypes::sizeText(max(0, $usage['limit'] - $usage['used'])), $lang['general']['storage_full']);
    }

    /**
     * Save a file if there is enough space
     *
     * Several files can be uploaded at the same time, so only one is saved at once.
     * Otherwise, they could all use the same free space.
     *
     * @param string $user_id
     *  The id of the owner of the file
     * @param string $file_id
     *  The id of the file
     * @param int $bytes
     *  The size of the file
     * @param callable $save
     *  A function that adds the row of the file
     * @return bool
     *  Return false if there is not enough space
     */
    public function save($user_id, $file_id, $bytes, callable $save): bool
    {
        $lock = 'uploady_' . ($this->getUsage($user_id)['is_guest'] ? 'guests' : substr(hash('sha256', $user_id), 0, 40));
        $this->lock('GET_LOCK(:name, 10)', $lock);

        try {
            if (!$this->hasSpace($user_id, $bytes)) {
                return false;
            }

            $save();
            $this->setSize($file_id, $bytes);

            return true;
        } finally {
            // The connection is used again by other requests, so it would keep the lock
            $this->lock('RELEASE_LOCK(:name)', $lock);
        }
    }

    /**
     * Store the size of a file
     *
     * @param string $file_id
     *  The id of the file
     * @param int $bytes
     *  The size
     * @return void
     */
    public function setSize($file_id, $bytes): void
    {
        try {
            $this->db->prepare("UPDATE files SET size = :size WHERE file_id = :file_id");
            $this->db->bind(":size", $bytes, \PDO::PARAM_INT);
            $this->db->bind(":file_id", $file_id, \PDO::PARAM_STR);
            $this->db->execute();
        } catch (\PDOException $e) {
            error_log("Uploady could not store the size of a file: " . $e->getMessage());
        }
    }

    /**
     * Delete the files whose time is over
     *
     * Other expired files are only deleted when somebody opens them.
     *
     * @param string $user_id
     *  The id of the owner
     * @param bool $is_guest
     *  Delete the expired files of all guests
     * @return int
     *  Return the number of deleted files
     */
    public function deleteExpired($user_id, $is_guest = false): int
    {
        $query = fn($can_expire) => "SELECT file_id, user_id, file_data, file_settings, is_banned, downloads, uploaded_at FROM files
             WHERE " . ($is_guest ? self::GUEST_FILES : "user_id = :user_id") . " AND {$can_expire}";

        try {
            $this->runForOwner($query('can_expire = 1'), $user_id, $is_guest);
        } catch (\PDOException) {
            // The column is missing if the database could not be upgraded
            $this->runForOwner(
                $query("(file_settings NOT LIKE '%\"days\":0%' OR file_settings LIKE '%\"limit_reached_at\"%')"),
                $user_id,
                $is_guest
            );
        }

        $access = new FileAccess($this->db, new Handler\UploadHandler($this->db), $this->utils);

        return count(array_filter($this->db->resultset(), fn($file) => $access->deleteIfExpired($file)));
    }

    /**
     * Run a query for the files of an owner
     *
     * @param string $query
     *  The SQL code
     * @param string $user_id
     *  The id of the owner
     * @param bool $is_guest
     *  The query is for all guests and has no id
     * @return void
     */
    private function runForOwner($query, $user_id, $is_guest): void
    {
        $this->db->prepare($query);
        $is_guest || $this->db->bind(":user_id", $user_id, \PDO::PARAM_STR);
        $this->db->execute();
    }

    /**
     * Get the space that all files use
     *
     * @return int
     */
    public function getTotal(): int
    {
        try {
            $this->db->prepare("SELECT COALESCE(SUM(size), 0) AS total FROM files");
            $this->db->execute();

            return (int) $this->db->single()->total;
        } catch (\PDOException) {
            return 0;
        }
    }

    /**
     * Convert the limit of a role
     *
     * @param string|null $limit
     *  The limit, for example 5 GB
     * @return int
     *  Return the bytes or 0 if there is no limit
     */
    public static function toBytes($limit): int
    {
        return (string) $limit === '' ? 0 : (int) (new \Farisc0de\PhpFileUploading\Utility())->sizeInBytes($limit);
    }

    /**
     * Run a function for locks
     *
     * @param string $function
     *  The SQL code
     * @param string $name
     *  The name of the lock
     * @return void
     */
    private function lock($function, $name): void
    {
        $this->db->prepare("SELECT {$function} AS result");
        $this->db->bind(":name", $name, \PDO::PARAM_STR);
        $this->db->execute();
        $this->db->single();
    }
}
