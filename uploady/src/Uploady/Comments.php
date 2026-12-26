<?php

namespace Uploady;

/**
 * Comments of users on the download page of a file
 *
 * Everybody who can open the file can read them.
 *
 * @package Uploady
 * @version 3.0.x
 * @author fariscode <farisksa79@gmail.com>
 * @license MIT
 * @link https://github.com/farisc0de/Uploady
 */
class Comments
{
    public const MAX_LENGTH = 1000;

    /**
     * Comments that a user can write in ten minutes
     */
    private const LIMIT = 10;

    /**
     * Comments class constructor
     *
     * @param \Uploady\Database $db
     *  An object from the Database class
     * @return void
     */
    public function __construct(private $db)
    {
    }

    /**
     * Check if the comments of a file are shown
     *
     * @param object $file
     *  The row of the file
     * @param array $settings
     *  The website settings
     * @return bool
     *  Return false if an admin or the owner turned them off
     */
    public static function isEnabled($file, $settings): bool
    {
        // The setting is missing if the database could not be upgraded
        return ($settings['comments_status'] ?? 0) == 1
            && empty(json_decode($file->file_settings, true)['comments_off']);
    }

    /**
     * Prepare a text that somebody entered
     *
     * @param mixed $text
     *  The text
     * @return string
     *  Return an empty text if nothing would be visible
     */
    public static function clean($text): string
    {
        if (!is_string($text) || !mb_check_encoding($text, 'UTF-8')) {
            return '';
        }

        $text = str_replace(["\r\n", "\r"], "\n", $text);
        // Remove control characters and long gaps
        $text = preg_replace('/[^\P{Cc}\n\t]/u', '', $text);
        $text = preg_replace('/\n\s*\n\s*\n/u', "\n\n", $text);

        return preg_match('/[\p{L}\p{N}\p{P}\p{S}]/u', $text) ? trim($text) : '';
    }

    /**
     * Add a comment
     *
     * @param object $file
     *  The row of the file
     * @param object $account
     *  The account of the author
     * @param mixed $text
     *  The text
     * @return string
     *  Return the name of the message for the author
     */
    public function add($file, $account, $text): string
    {
        $text = self::clean($text);

        if ($text === '' || mb_strlen($text) > self::MAX_LENGTH) {
            return 'comment_length';
        }

        if (!(new RateLimiter($this->db))->allow('comment', $account->id, self::LIMIT, 600)) {
            return 'comment_limit';
        }

        $this->db->prepare("INSERT INTO comments (file_id, user_id, text, created_at) VALUES (:file_id, :user_id, :text, :now)");
        $this->db->bind(":file_id", $file->file_id, \PDO::PARAM_STR);
        $this->db->bind(":user_id", $account->id, \PDO::PARAM_INT);
        $this->db->bind(":text", $text, \PDO::PARAM_STR);
        // The database can have another timezone
        $this->db->bind(":now", date('Y-m-d H:i:s'), \PDO::PARAM_STR);
        $this->db->execute();

        return 'comment_added';
    }

    /**
     * Get one page of the comments of a file
     *
     * @param string $file_id
     *  The id of the file
     * @param int $limit
     *  The number of comments
     * @param int $offset
     *  The number of comments to skip
     * @return array
     *  Return the latest comments first
     */
    public function getPage($file_id, int $limit, int $offset): array
    {
        $this->db->prepare(
            "SELECT comments.*, users.username, users.user_id AS owner_id FROM comments
             JOIN users ON users.id = comments.user_id
             WHERE comments.file_id = :file_id ORDER BY comments.id DESC LIMIT {$limit} OFFSET {$offset}"
        );
        $this->db->bind(":file_id", $file_id, \PDO::PARAM_STR);
        $this->db->execute();

        return $this->db->resultset();
    }

    /**
     * Get a comment
     *
     * @param int $id
     *  The id of the comment
     * @return object|null
     */
    public function get(int $id): ?object
    {
        $this->db->prepare("SELECT * FROM comments WHERE id = :id");
        $this->db->bind(":id", $id, \PDO::PARAM_INT);
        $this->db->execute();

        return $this->db->single() ?: null;
    }

    /**
     * Count the comments of several files
     *
     * @param array $files
     *  The rows of the files
     * @return array
     *  Return the number for each file id. Files without comments are missing
     */
    public function count(array $files): array
    {
        if (!$files) {
            return [];
        }

        $files = array_values($files);
        $names = array_map(fn($index) => ":file_{$index}", array_keys($files));

        try {
            $this->db->prepare(
                "SELECT file_id, COUNT(*) AS total FROM comments WHERE file_id IN (" . implode(', ', $names) . ") GROUP BY file_id"
            );

            foreach ($files as $index => $file) {
                $this->db->bind($names[$index], $file->file_id, \PDO::PARAM_STR);
            }

            $this->db->execute();

            return array_column($this->db->resultset(), 'total', 'file_id');
        } catch (\PDOException) {
            // The table is missing if the database could not be upgraded
            return [];
        }
    }

    /**
     * Delete a comment
     *
     * @param int $id
     *  The id of the comment
     * @return void
     */
    public function delete(int $id): void
    {
        $this->deleteBy('id', $id);
    }

    /**
     * Delete the comments of a file that is deleted
     *
     * @param string $file_id
     *  The id of the file
     * @return void
     */
    public function deleteByFile($file_id): void
    {
        $this->deleteBy('file_id', (string) $file_id);
    }

    /**
     * Delete the comments that a user wrote
     *
     * @param int $id
     *  The id of the account
     * @return void
     */
    public function deleteByUser(int $id): void
    {
        $this->deleteBy('user_id', $id);
    }

    /**
     * Delete comments
     *
     * @param string $column
     *  The name of the column
     * @param string|int $value
     *  Its value
     * @return void
     */
    private function deleteBy($column, $value): void
    {
        try {
            $this->db->prepare("DELETE FROM comments WHERE {$column} = :value");
            $this->db->bind(":value", $value, is_int($value) ? \PDO::PARAM_INT : \PDO::PARAM_STR);
            $this->db->execute();
        } catch (\PDOException $e) {
            // Files and accounts must still be deleted if the table is missing
            error_log("Uploady could not delete comments: " . $e->getMessage());
        }
    }
}
