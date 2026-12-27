<?php

namespace Uploady;

/**
 * Decide who can download a file and count the downloads
 *
 * @package Uploady
 * @version 3.0.x
 * @author fariscode <farisksa79@gmail.com>
 * @license MIT
 * @link https://github.com/farisc0de/Uploady
 */
class FileAccess
{
    /**
     * Seconds in which a visitor can resume a download without counting it again
     */
    public const RESUME_TIME = 24 * 3600;

    /**
     * Wrong passwords that a visitor can enter in 15 minutes
     */
    private const VISITOR_ATTEMPTS = 10;

    /**
     * Wrong passwords for a file in an hour. Attackers can use many addresses
     */
    private const FILE_ATTEMPTS = 100;

    /**
     * File access class constructor
     *
     * @param \Uploady\Database $db
     *  An object from the Database class
     * @param \Uploady\Handler\UploadHandler $handler
     *  An object from the UploadHandler class
     * @param \Uploady\Utils $utils
     *  An object from the Utils class
     * @return void
     */
    public function __construct(private $db, private $handler, private $utils)
    {
    }

    /**
     * Find the file of a direct link
     *
     * @param string $user_id
     *  The folder in the link
     * @param string $name
     *  The name in the link
     * @return object|null
     *  Return the row of the file or null if there is none
     */
    public function findByPath($user_id, $name): ?object
    {
        // The other names can be written in several ways in the JSON data
        $is_simple = preg_match('/^[\w.-]+$/', $name) === 1;

        $this->db->prepare(
            "SELECT * FROM files WHERE user_id = :user_id" . ($is_simple ? " AND file_data LIKE :name" : "")
        );

        $this->db->bind(":user_id", $user_id, \PDO::PARAM_STR);

        if ($is_simple) {
            $this->db->bind(":name", '%"' . addcslashes($name, '_%') . '"%', \PDO::PARAM_STR);
        }

        $this->db->execute();

        foreach ($this->db->resultset() as $file) {
            if ($this->utils->getStoredFilename(json_decode($file->file_data)) === $name) {
                return $file;
            }
        }

        return null;
    }

    /**
     * Check if a file can be downloaded, and delete it if its time is over
     *
     * @param object $file
     *  The row of the file
     * @return bool
     *  Return false if the file is blocked or expired, or if its download limit is
     *  reached
     */
    public function isAvailable($file): bool
    {
        if ($this->deleteIfExpired($file)) {
            return false;
        }

        $max = $this->maxDownloads($file);

        return !$this->isBlocked($file) && ($max === 0 || $file->downloads < $max);
    }

    /**
     * Delete a file if its time is over
     *
     * @param object $file
     *  The row of the file
     * @return bool
     *  Return true if it was deleted
     */
    public function deleteIfExpired($file): bool
    {
        $settings = json_decode($file->file_settings, true);
        $days = (int) ($settings['delete_at']['days'] ?? 0);

        // Visitors who already have a part of the file need some time to get the rest,
        // and the owner can still raise the limit
        $limit_is_old = ($settings['limit_reached_at'] ?? PHP_INT_MAX) < time() - self::RESUME_TIME;

        if (($days > 0 && time() - strtotime($file->uploaded_at) >= $days * 24 * 3600) || $limit_is_old) {
            $this->handler->deleteFileAsAdmin($file->file_id);
            $this->utils->deleteUploadedFile($file->user_id, json_decode($file->file_data));

            return true;
        }

        return false;
    }

    /**
     * Get the download limit of a file
     *
     * @param object $file
     *  The row of the file
     * @return int
     *  Return the number of downloads or 0 if there is no limit
     */
    public function maxDownloads($file): int
    {
        return (int) (json_decode($file->file_settings, true)['delete_at']['downloads'] ?? 0);
    }

    /**
     * Get the longest time that the owner can keep a file
     *
     * A new limit of the role does not change files that already have more time.
     *
     * @param array $settings
     *  The settings of the file
     * @param int $role_days
     *  The limit of the role
     * @return int
     *  Return the days after the upload or 0 if there is no limit
     */
    public static function maxDays(array $settings, int $role_days): int
    {
        $days = (int) ($settings['delete_at']['days'] ?? 0);

        return $role_days > 0 && $days > 0 ? max($role_days, $days) : 0;
    }

    /**
     * Get the last day of a file
     *
     * @param object $file
     *  The row of the file
     * @return string
     *  Return the date or an empty string if the file does not expire
     */
    public function expiryDate($file): string
    {
        $days = (int) (json_decode($file->file_settings, true)['delete_at']['days'] ?? 0);

        return $days > 0 ? date('Y-m-d', strtotime($file->uploaded_at) + $days * 24 * 3600) : '';
    }

    /**
     * Count a download
     *
     * This is a single query, so parallel downloads can't exceed the limit.
     *
     * @param object $file
     *  The row of the file
     * @return bool
     *  Return false if the limit is already reached
     */
    public function countDownload($file): bool
    {
        $max = $this->maxDownloads($file);

        $this->db->prepare(
            "UPDATE files SET downloads = COALESCE(downloads, 0) + 1 WHERE file_id = :file_id"
                . ($max > 0 ? " AND COALESCE(downloads, 0) < :max" : "")
        );

        $this->db->bind(":file_id", $file->file_id, \PDO::PARAM_STR);

        if ($max > 0) {
            $this->db->bind(":max", $max, \PDO::PARAM_INT);
        }

        $this->db->execute();

        if ($this->db->rowCount() === 0) {
            return false;
        }

        if ($max > 0 && $file->downloads + 1 >= $max) {
            $this->handler->updateFileSettings($file->file_id, $file->user_id, json_encode(
                ['limit_reached_at' => time()] + json_decode($file->file_settings, true)
            ));
        }

        return true;
    }

    /**
     * Remember that the download of this visitor is counted
     *
     * @param object $file
     *  The row of the file
     * @return void
     */
    public function allowResume($file): void
    {
        $_SESSION['downloads'][$file->file_id] = time();
    }

    /**
     * Check if this visitor can get the rest of a file without counting it again
     *
     * @param object $file
     *  The row of the file
     * @return bool
     */
    public function canResume($file): bool
    {
        return ($_SESSION['downloads'][$file->file_id] ?? 0) > time() - self::RESUME_TIME;
    }

    /**
     * Check if the visitor uploaded the file or is an admin
     *
     * A blocked file can only be opened by admins.
     *
     * @param object $file
     *  The row of the file
     * @param \Uploady\User $user
     *  An object from the User class
     * @return bool
     */
    public function canManage($file, $user): bool
    {
        if (!isset($_SESSION['loggedin'])) {
            return !$this->isBlocked($file) && ($_SESSION['user_id'] ?? null) === $file->user_id;
        }

        // The account is not known before the 2FA code is entered
        $account = empty($_SESSION['OTP']) ? null : $user->getSessionAccount();

        return $account && ($account->role == 3 || (!$this->isBlocked($file) && $account->user_id === $file->user_id));
    }

    /**
     * Check if an admin blocked the file
     *
     * @param object $file
     *  The row of the file
     * @return bool
     */
    public function isBlocked($file): bool
    {
        return !empty($file->is_banned);
    }

    /**
     * Get the hash of the password of a file
     *
     * @param object $file
     *  The row of the file
     * @return string|null
     *  Return null if the file has no password
     */
    private function getPassword($file): ?string
    {
        return json_decode($file->file_settings, true)['password'] ?? null;
    }

    /**
     * Check if a file has a password
     *
     * @param object $file
     *  The row of the file
     * @return bool
     */
    public function hasPassword($file): bool
    {
        return $this->getPassword($file) !== null;
    }

    /**
     * Check if this visitor has to enter the password of a file
     *
     * @param object $file
     *  The row of the file
     * @return bool
     */
    public function isLocked($file): bool
    {
        $password = $this->getPassword($file);

        // A new password locks the file again for everyone
        return $password !== null
            && !hash_equals(hash("sha256", $password), $_SESSION['unlocked'][$file->file_id] ?? '');
    }

    /**
     * Open a file with its password
     *
     * @param object $file
     *  The row of the file
     * @param string $password
     *  The password that was entered
     * @param string $visitor
     *  The IP address of the visitor
     * @return bool|null
     *  Return null if there were too many wrong passwords
     */
    public function unlock($file, $password, $visitor): ?bool
    {
        $limiter = new RateLimiter($this->db);

        if (
            $limiter->isReached('password_visitor', "{$visitor}|{$file->file_id}", self::VISITOR_ATTEMPTS) ||
            $limiter->isReached('password_file', $file->file_id, self::FILE_ATTEMPTS)
        ) {
            return null;
        }

        if (!password_verify($password, (string) $this->getPassword($file))) {
            $limiter->allow('password_visitor', "{$visitor}|{$file->file_id}", self::VISITOR_ATTEMPTS, 900);
            $limiter->allow('password_file', $file->file_id, self::FILE_ATTEMPTS);

            return false;
        }

        $_SESSION['unlocked'][$file->file_id] = hash("sha256", $this->getPassword($file));

        return true;
    }
}
