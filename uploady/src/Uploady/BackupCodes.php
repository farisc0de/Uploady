<?php

namespace Uploady;

/**
 * Codes for a login without the phone
 *
 * Every code works once. Only hashes are stored, so the codes can't be shown again.
 *
 * @package Uploady
 * @version 3.0.x
 * @author fariscode <farisksa79@gmail.com>
 * @license MIT
 * @link https://github.com/farisc0de/Uploady
 */
class BackupCodes
{
    private const COUNT = 10;

    /**
     * Letters and digits that do not look like each other
     */
    private const CHARACTERS = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    /**
     * Characters without the dashes. There are more than 10^17 codes
     */
    private const LENGTH = 12;

    /**
     * Backup codes class constructor
     *
     * @param \Uploady\Database $db
     *  An object from the Database class
     * @return void
     */
    public function __construct(private $db)
    {
    }

    /**
     * Create new codes. The old ones stop working
     *
     * @param int $user_id
     *  The id of the account
     * @return array
     *  Return the codes, or an empty array if they could not be stored
     */
    public function create(int $user_id): array
    {
        $codes = [];

        while (count($codes) < self::COUNT) {
            $code = '';

            for ($i = 0; $i < self::LENGTH; $i++) {
                $code .= self::CHARACTERS[random_int(0, strlen(self::CHARACTERS) - 1)];
            }

            $codes[$code] = implode('-', str_split($code, 4));
        }

        try {
            $this->db->exec('START TRANSACTION');
            $this->deleteAll($user_id);

            foreach (array_keys($codes) as $code) {
                $this->db->prepare("INSERT INTO backup_codes (user_id, code_hash) VALUES (:user_id, :hash)");
                $this->db->bind(":user_id", $user_id, \PDO::PARAM_INT);
                $this->db->bind(":hash", $this->hash($user_id, $code), \PDO::PARAM_STR);
                $this->db->execute();
            }

            $this->db->exec('COMMIT');
        } catch (\PDOException $e) {
            // The table is missing if the database could not be upgraded
            $this->db->exec('ROLLBACK');
            error_log("Uploady could not create backup codes: " . $e->getMessage());

            return [];
        }

        return array_values($codes);
    }

    /**
     * Use a code. It does not work again after that
     *
     * @param int $user_id
     *  The id of the account
     * @param mixed $code
     *  The code that was entered. Spaces, dashes and small letters are accepted
     * @return bool
     *  Return true if the code is correct
     */
    public function use(int $user_id, $code): bool
    {
        $code = is_string($code) ? preg_replace('/[^A-Z0-9]/', '', strtoupper($code)) : '';

        if (strlen($code) !== self::LENGTH) {
            return false;
        }

        try {
            // Only one request can delete the row, so a code can't be used twice at once
            $this->db->prepare("DELETE FROM backup_codes WHERE user_id = :user_id AND code_hash = :hash");
            $this->db->bind(":user_id", $user_id, \PDO::PARAM_INT);
            $this->db->bind(":hash", $this->hash($user_id, $code), \PDO::PARAM_STR);
            $this->db->execute();

            return $this->db->rowCount() === 1;
        } catch (\PDOException) {
            return false;
        }
    }

    /**
     * Count the codes that are left
     *
     * @param int $user_id
     *  The id of the account
     * @return int
     */
    public function count(int $user_id): int
    {
        try {
            $this->db->prepare("SELECT COUNT(*) AS total FROM backup_codes WHERE user_id = :user_id");
            $this->db->bind(":user_id", $user_id, \PDO::PARAM_INT);
            $this->db->execute();

            return (int) $this->db->single()->total;
        } catch (\PDOException) {
            return 0;
        }
    }

    /**
     * Delete the codes of an account, for example if 2FA is turned off
     *
     * @param int $user_id
     *  The id of the account
     * @return void
     */
    public function delete(int $user_id): void
    {
        try {
            $this->deleteAll($user_id);
        } catch (\PDOException $e) {
            error_log("Uploady could not delete backup codes: " . $e->getMessage());
        }
    }

    /**
     * Delete all codes of an account
     *
     * @param int $user_id
     *  The id of the account
     * @return void
     */
    private function deleteAll(int $user_id): void
    {
        $this->db->prepare("DELETE FROM backup_codes WHERE user_id = :user_id");
        $this->db->bind(":user_id", $user_id, \PDO::PARAM_INT);
        $this->db->execute();
    }

    /**
     * Get the hash of a code
     *
     * The codes are random and long, so a fast hash is enough.
     *
     * @param int $user_id
     *  The id of the account
     * @param string $code
     *  The code without dashes
     * @return string
     */
    private function hash(int $user_id, $code): string
    {
        return hash('sha256', "{$user_id}|{$code}");
    }
}
