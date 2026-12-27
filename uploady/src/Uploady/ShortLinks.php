<?php

namespace Uploady;

/**
 * Create short links for files
 *
 * A link looks like https://example.com/?f=Kx7mQ2pR9b. It works on every web server
 * without extra rules.
 *
 * @package Uploady
 * @version 3.0.x
 * @author fariscode <farisksa79@gmail.com>
 * @license MIT
 * @link https://github.com/farisc0de/Uploady
 */
class ShortLinks
{
    /**
     * Letters and digits that do not look like each other
     */
    private const CHARACTERS = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /**
     * Everyone who knows the link can open the file, so it must not be possible to
     * find links by trying. This length has more than 10^17 codes
     */
    private const LENGTH = 10;

    /**
     * Short links class constructor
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
     * Get the link of a file
     *
     * The code is created when the link is shown for the first time, so files from older
     * versions also get one.
     *
     * @param object $file
     *  The row of the file
     * @return string
     *  Return the long link if no short one could be created
     */
    public function getLink($file): string
    {
        $code = $file->short_code ?? $this->createCode($file->file_id);

        return $this->utils->siteUrl($code === null
            ? '/download.php?file_id=' . urlencode($file->file_id)
            : "/?f={$code}");
    }

    /**
     * Find the file of a code
     *
     * @param mixed $code
     *  The code from the address
     * @return string|null
     *  Return the id of the file
     */
    public function findFile($code): ?string
    {
        if (!is_string($code) || !preg_match('/^[a-zA-Z0-9]{' . self::LENGTH . '}$/D', $code)) {
            return null;
        }

        try {
            $this->db->prepare("SELECT file_id FROM files WHERE short_code = :code");
            $this->db->bind(":code", $code, \PDO::PARAM_STR);
            $this->db->execute();

            return $this->db->single()->file_id ?? null;
        } catch (\PDOException) {
            // The column is missing if the database could not be upgraded
            return null;
        }
    }

    /**
     * Create the code of a file
     *
     * @param string $file_id
     *  The id of the file
     * @return string|null
     */
    private function createCode($file_id): ?string
    {
        try {
            // Another request can create the code at the same time, so only an empty one
            // is replaced and the stored one is used
            $this->db->prepare("UPDATE files SET short_code = :code WHERE file_id = :file_id AND short_code IS NULL");
            $this->db->bind(":code", self::randomCode(), \PDO::PARAM_STR);
            $this->db->bind(":file_id", $file_id, \PDO::PARAM_STR);
            $this->db->execute();

            $this->db->prepare("SELECT short_code FROM files WHERE file_id = :file_id");
            $this->db->bind(":file_id", $file_id, \PDO::PARAM_STR);
            $this->db->execute();

            return $this->db->single()->short_code ?? null;
        } catch (\PDOException $e) {
            error_log("Uploady could not create a short link: " . $e->getMessage());

            return null;
        }
    }

    /**
     * Create a random code
     *
     * @return string
     */
    public static function randomCode(): string
    {
        $code = '';

        for ($i = 0; $i < self::LENGTH; $i++) {
            $code .= self::CHARACTERS[random_int(0, strlen(self::CHARACTERS) - 1)];
        }

        return $code;
    }
}
