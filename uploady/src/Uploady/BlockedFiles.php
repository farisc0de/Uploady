<?php

namespace Uploady;

/**
 * Block files, so nobody can open them or upload them again
 *
 * @package Uploady
 * @version 3.0.x
 * @author fariscode <farisksa79@gmail.com>
 * @license MIT
 * @link https://github.com/farisc0de/Uploady
 */
class BlockedFiles
{
    /**
     * Blocked files class constructor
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
     * Block a file and all copies of it
     *
     * @param object $file
     *  The row of the file
     * @return void
     */
    public function block($file): void
    {
        $hash = $this->getHash($file);

        if ($hash) {
            // The content stays blocked if the file is deleted
            $this->db->prepare("INSERT IGNORE INTO blocked_files (hash, filename, created_at) VALUES (:hash, :filename, :now)");
            $this->db->bind(":hash", $hash, \PDO::PARAM_STR);
            // The database can have another timezone
            $this->db->bind(":now", date('Y-m-d H:i:s'), \PDO::PARAM_STR);
            $this->db->bind(":filename", mb_substr(json_decode($file->file_data)->filename ?? '', 0, 255), \PDO::PARAM_STR);
            $this->db->execute();
        }

        $this->setBlocked($hash, $file->file_id, 1);
    }

    /**
     * Unblock a file and all copies of it
     *
     * @param object $file
     *  The row of the file
     * @return void
     */
    public function unblock($file): void
    {
        $hash = $this->getHash($file);

        if ($hash) {
            $this->unblockHash($hash);
        }

        $this->setBlocked($hash, $file->file_id, 0);
    }

    /**
     * Unblock a content, for example of a file that was deleted
     *
     * @param string $hash
     *  The SHA-256 hash
     * @return void
     */
    public function unblockHash($hash): void
    {
        $this->db->prepare("DELETE FROM blocked_files WHERE hash = :hash");
        $this->db->bind(":hash", $hash, \PDO::PARAM_STR);
        $this->db->execute();

        $this->setBlocked($hash, '', 0);
    }

    /**
     * Get all blocked contents
     *
     * @return array
     *  Return the rows with hash, filename and created_at
     */
    public function getAll(): array
    {
        $this->db->prepare("SELECT * FROM blocked_files ORDER BY created_at DESC, hash");
        $this->db->execute();

        return $this->db->resultset();
    }

    /**
     * Check if the content of an upload is blocked
     *
     * @param string $path
     *  The path of the uploaded file
     * @return bool
     */
    public function isBlocked($path): bool
    {
        if (!is_file($path)) {
            return false;
        }

        try {
            $this->db->prepare("SELECT 1 FROM blocked_files LIMIT 1");
            $this->db->execute();

            // Reading a large file takes some time, so only do it if something is blocked
            if (!$this->db->single()) {
                return false;
            }

            $this->db->prepare("SELECT 1 FROM blocked_files WHERE hash = :hash");
            $this->db->bind(":hash", hash_file("sha256", $path), \PDO::PARAM_STR);
            $this->db->execute();

            return (bool) $this->db->single();
        } catch (\PDOException $e) {
            // The table is missing if the database could not be upgraded. Nothing can
            // be blocked without it
            if ($e->getCode() === "42S02") {
                return false;
            }

            throw $e;
        }
    }

    /**
     * Get the hash of a file
     *
     * @param object $file
     *  The row of the file
     * @return string|null
     */
    private function getHash($file): ?string
    {
        $data = json_decode($file->file_data);
        $path = FileResponse::findPath($file->user_id, $this->utils->getStoredFilename($data));

        // The stored hash can be from before the file was edited
        $hash = $path ? hash_file("sha256", $path) : ($data->hash ?? '');

        return preg_match('/^[0-9a-f]{64}$/', (string) $hash) ? $hash : null;
    }

    /**
     * Change the state of a file and its copies
     *
     * @param string|null $hash
     *  The SHA-256 hash
     * @param string $file_id
     *  The id of the file, because old files can have no hash
     * @param int $is_blocked
     *  1 or 0
     * @return void
     */
    private function setBlocked($hash, $file_id, $is_blocked): void
    {
        $this->db->prepare("UPDATE files SET is_banned = :is_blocked WHERE file_id = :file_id" . ($hash ? " OR file_data LIKE :hash" : ""));
        $this->db->bind(":is_blocked", $is_blocked, \PDO::PARAM_INT);
        $this->db->bind(":file_id", $file_id, \PDO::PARAM_STR);

        if ($hash) {
            $this->db->bind(":hash", "%\"{$hash}\"%", \PDO::PARAM_STR);
        }

        $this->db->execute();
    }
}
