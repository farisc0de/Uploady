<?php

namespace Uploady;

/**
 * Drafts and earlier versions of the custom code
 *
 * They are in the database, because everybody can open the files in the upload folder.
 * The code that visitors get is in a file, see CustomFiles.
 *
 * @package Uploady
 * @version 3.0.x
 * @author fariscode <farisksa79@gmail.com>
 * @license MIT
 * @link https://github.com/farisc0de/Uploady
 */
class CustomCode
{
    public const TYPES = ['css', 'js', 'head'];

    /**
     * Bytes of a code
     */
    public const MAX_LENGTH = 500_000;

    /**
     * Versions that are kept for each type, with the current one
     */
    private const VERSIONS = 10;

    /**
     * Custom code class constructor
     *
     * @param \Uploady\Database $db
     *  An object from the Database class
     * @return void
     */
    public function __construct(private $db)
    {
    }

    /**
     * Check a code that somebody entered
     *
     * @param mixed $type
     *  css, js or head
     * @param mixed $code
     *  The code
     * @return bool
     */
    public static function isValid($type, $code): bool
    {
        return in_array($type, self::TYPES, true) && is_string($code) && strlen($code) <= self::MAX_LENGTH;
    }

    /**
     * Show a code to all visitors
     *
     * @param string $type
     *  css, js or head
     * @param string $code
     *  The code
     * @param string $username
     *  The name of the admin
     * @return bool
     *  Return false if the file could not be written
     */
    public function publish($type, $code, $username): bool
    {
        $current = CustomFiles::code($type);
        $versions = $this->getVersions($type);

        $newest = $versions ? $this->getVersion($versions[0]->id)->code : '';

        // The code of older versions of Uploady has no history yet, and somebody can change
        // the file on the server
        if ($current !== $newest) {
            $this->add($type, $current, '', false);
        }

        if (!CustomFiles::save(CustomFiles::codeName($type), $code)) {
            return false;
        }

        if ($code !== $current) {
            $this->add($type, $code, $username, false);
            $this->deleteOldVersions($type);
        }

        $this->deleteDraft($type);

        return true;
    }

    /**
     * Get the earlier versions of a code, without the code
     *
     * @param string $type
     *  css, js or head
     * @return array
     *  Return the rows with id, username, created_at and size. The newest is first
     */
    public function getVersions($type): array
    {
        $this->run("SELECT id, username, created_at, LENGTH(code) AS size FROM custom_code WHERE type = :type AND is_draft = 0 ORDER BY id DESC", $type);

        return $this->db->resultset();
    }

    /**
     * Get an earlier version
     *
     * @param mixed $id
     *  The id of the version
     * @return object|null
     *  Return the row
     */
    public function getVersion($id): ?object
    {
        $this->db->prepare("SELECT * FROM custom_code WHERE id = :id AND is_draft = 0");
        $this->db->bind(":id", is_scalar($id) ? (int) $id : 0, \PDO::PARAM_INT);
        $this->db->execute();

        return $this->db->single() ?: null;
    }

    /**
     * Get a code that is not published yet
     *
     * @param string $type
     *  css, js or head
     * @return object|null
     *  Return the row
     */
    public function getDraft($type): ?object
    {
        $this->run("SELECT * FROM custom_code WHERE type = :type AND is_draft = 1 ORDER BY id DESC LIMIT 1", $type);

        return $this->db->single() ?: null;
    }

    /**
     * Save a code for the preview
     *
     * @param string $type
     *  css, js or head
     * @param string $code
     *  The code
     * @param string $username
     *  The name of the admin
     * @return void
     */
    public function saveDraft($type, $code, $username): void
    {
        // Browsers send forms with other line ends
        $code = str_replace("\r\n", "\n", $code);

        $this->deleteDraft($type);

        if ($code !== str_replace("\r\n", "\n", CustomFiles::code($type))) {
            $this->add($type, $code, $username, true);
        }
    }

    /**
     * Delete a code that is not published
     *
     * @param string $type
     *  css, js or head
     * @return void
     */
    public function deleteDraft($type): void
    {
        $this->run("DELETE FROM custom_code WHERE type = :type AND is_draft = 1", $type);
    }

    /**
     * Get the code of the preview
     *
     * @param string $type
     *  css, js or head
     * @return string
     *  Return the draft, or the published code if there is none
     */
    public function getPreview($type): string
    {
        return $this->getDraft($type)->code ?? CustomFiles::code($type);
    }

    /**
     * Add a row
     *
     * @param string $type
     *  css, js or head
     * @param string $code
     *  The code
     * @param string $username
     *  The name of the admin
     * @param bool $is_draft
     *  The code is not published
     * @return void
     */
    private function add($type, $code, $username, bool $is_draft): void
    {
        $this->db->prepare("INSERT INTO custom_code (type, code, username, is_draft, created_at) VALUES (:type, :code, :username, :is_draft, :now)");
        $this->db->bind(":type", $type, \PDO::PARAM_STR);
        $this->db->bind(":code", $code, \PDO::PARAM_STR);
        $this->db->bind(":username", $username, \PDO::PARAM_STR);
        $this->db->bind(":is_draft", (int) $is_draft, \PDO::PARAM_INT);
        $this->db->bind(":now", time(), \PDO::PARAM_INT);
        $this->db->execute();
    }

    /**
     * Only keep the newest versions
     *
     * @param string $type
     *  css, js or head
     * @return void
     */
    private function deleteOldVersions($type): void
    {
        foreach (array_slice($this->getVersions($type), self::VERSIONS) as $version) {
            $this->db->prepare("DELETE FROM custom_code WHERE id = :id");
            $this->db->bind(":id", $version->id, \PDO::PARAM_INT);
            $this->db->execute();
        }
    }

    /**
     * Run a query for a type
     *
     * @param string $query
     *  The SQL code
     * @param string $type
     *  css, js or head
     * @return void
     */
    private function run($query, $type): void
    {
        $this->db->prepare($query);
        $this->db->bind(":type", $type, \PDO::PARAM_STR);
        $this->db->execute();
    }
}
