<?php

namespace Uploady;

/**
 * Tags that users give their own files
 *
 * They are only shown to the owner and to admins, because they can be private.
 *
 * @package Uploady
 * @version 3.0.x
 * @author fariscode <farisksa79@gmail.com>
 * @license MIT
 * @link https://github.com/farisc0de/Uploady
 */
class Tags
{
    public const MAX_TAGS = 10;
    public const MAX_LENGTH = 30;

    /**
     * Tags class constructor
     *
     * @param \Uploady\Database $db
     *  An object from the Database class
     * @return void
     */
    public function __construct(private $db)
    {
    }

    /**
     * Read the tags that somebody entered
     *
     * @param mixed $input
     *  The tags with commas between them
     * @return array
     *  Return every tag once, also if it was written with other capital letters
     */
    public static function parse($input): array
    {
        if (!is_string($input) || !mb_check_encoding($input, 'UTF-8')) {
            return [];
        }

        $tags = [];

        // The second comma is the Arabic one
        foreach (preg_split('/[,،\r\n]/u', $input) as $tag) {
            // Quotes and backslashes would be changed in the JSON data
            $tag = preg_replace('/[\p{Cc}\p{Z}"\x5C]+/u', ' ', $tag);
            $tag = trim(mb_substr(ltrim($tag, ' #'), 0, self::MAX_LENGTH));

            if ($tag !== '') {
                $tags += [self::key($tag) => $tag];
            }
        }

        return array_values($tags);
    }

    /**
     * Get the tags of a file
     *
     * @param object $file
     *  The row of the file
     * @return array
     */
    public static function get($file): array
    {
        return json_decode($file->tags ?? '', true) ?: [];
    }

    /**
     * Get the SQL pattern that finds the files with a tag
     *
     * @param string $tag
     *  A tag from the parse function
     * @return string
     */
    public static function pattern($tag): string
    {
        return '%' . addcslashes(substr(self::encode([$tag]), 1, -1), '%_\\') . '%';
    }

    /**
     * Get all tags of a user
     *
     * @param string $user_id
     *  The id of the owner
     * @return array
     *  Return the tags in the order of the alphabet
     */
    public function getAll($user_id): array
    {
        try {
            $this->db->prepare("SELECT DISTINCT tags FROM files WHERE user_id = :user_id AND tags IS NOT NULL");
            $this->db->bind(":user_id", $user_id, \PDO::PARAM_STR);
            $this->db->execute();
        } catch (\PDOException) {
            // The column is missing if the database could not be upgraded
            return [];
        }

        $tags = [];

        foreach ($this->db->resultset() as $file) {
            foreach (self::get($file) as $tag) {
                $tags += [self::key($tag) => $tag];
            }
        }

        ksort($tags, SORT_STRING);

        return array_values($tags);
    }

    /**
     * Replace the tags of a file
     *
     * @param object $file
     *  The row of the file
     * @param array $tags
     *  Tags from the parse function
     * @return bool
     *  Return false if there are too many or if they could not be stored
     */
    public function set($file, array $tags): bool
    {
        if (count($tags) > self::MAX_TAGS) {
            return false;
        }

        // "Work" and "work" are the same tag, so the first one is used
        $known = [];

        foreach ($this->getAll($file->user_id) as $tag) {
            $known[self::key($tag)] = $tag;
        }

        $tags = array_map(fn($tag) => $known[self::key($tag)] ?? $tag, $tags);

        try {
            $this->db->prepare("UPDATE files SET tags = :tags WHERE file_id = :file_id AND user_id = :user_id");
            $this->db->bind(":tags", $tags ? self::encode($tags) : null, $tags ? \PDO::PARAM_STR : \PDO::PARAM_NULL);
            $this->db->bind(":file_id", $file->file_id, \PDO::PARAM_STR);
            $this->db->bind(":user_id", $file->user_id, \PDO::PARAM_STR);

            return $this->db->execute();
        } catch (\PDOException $e) {
            error_log("Uploady could not store the tags: " . $e->getMessage());

            return false;
        }
    }

    /**
     * Add tags to a file
     *
     * @param object $file
     *  The row of the file
     * @param array $tags
     *  Tags from the parse function
     * @return bool
     */
    public function add($file, array $tags): bool
    {
        return $this->set($file, self::parse(implode(',', [...self::get($file), ...$tags])));
    }

    /**
     * Remove tags from a file
     *
     * @param object $file
     *  The row of the file
     * @param array $tags
     *  Tags from the parse function
     * @return bool
     */
    public function remove($file, array $tags): bool
    {
        $keys = array_map(fn($tag) => self::key($tag), $tags);

        return $this->set($file, array_values(array_filter(
            self::get($file),
            fn($tag) => !in_array(self::key($tag), $keys, true)
        )));
    }

    /**
     * Get the text that is the same for a tag with other capital letters
     *
     * @param string $tag
     *  The tag
     * @return string
     *  It starts with a sign, because PHP changes keys like 2026 to numbers
     */
    private static function key($tag): string
    {
        return '#' . mb_strtolower($tag);
    }

    /**
     * Convert tags to the text in the database
     *
     * @param array $tags
     *  The tags
     * @return string
     */
    private static function encode(array $tags): string
    {
        return json_encode(array_values($tags), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
