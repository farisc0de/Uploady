<?php

namespace Uploady;

/**
 * Limit how often something can be done
 *
 * @package Uploady
 * @version 3.0.x
 * @author fariscode <farisksa79@gmail.com>
 * @license MIT
 * @link https://github.com/farisc0de/Uploady
 */
class RateLimiter
{
    /**
     * Database Connection
     *
     * @var \Uploady\Database
     */
    private $db;

    /**
     * Rate limiter class constructor
     *
     * @param \Uploady\Database $database
     *  An object from the Database class
     * @return void
     */
    public function __construct($database)
    {
        $this->db = $database;
    }

    /**
     * Count an attempt and check if it is allowed
     *
     * @param string $action
     *  The name of the limit
     * @param string $key
     *  Who or what is limited, for example an IP address
     * @param int $max
     *  The number of allowed attempts
     * @param int $seconds
     *  The time after which the attempts are counted from zero again
     * @return bool
     *  Return false if there were too many attempts
     */
    public function allow($action, $key, $max, $seconds = 3600): bool
    {
        $id = hash("sha256", "{$action}|{$key}");

        try {
            try {
                return $this->hit($id, $seconds) <= $max;
            } catch (\PDOException $e) {
                // The table does not exist before the first use
                if ($e->getCode() !== "42S02") {
                    throw $e;
                }

                $this->db->exec("CREATE TABLE IF NOT EXISTS rate_limits (
                    id CHAR(64) PRIMARY KEY,
                    hits INT UNSIGNED NOT NULL,
                    expires_at INT UNSIGNED NOT NULL,
                    INDEX (expires_at)
                )");

                return $this->hit($id, $seconds) <= $max;
            }
        } catch (\PDOException $e) {
            // The forms must still work if the table can't be created
            error_log("Uploady could not limit {$action}: " . $e->getMessage());

            return true;
        }
    }

    /**
     * Check if there were too many attempts without counting a new one
     *
     * @param string $action
     *  The name of the limit
     * @param string $key
     *  Who or what is limited
     * @param int $max
     *  The number of allowed attempts
     * @return bool
     *  Return true if no attempt is left
     */
    public function isReached($action, $key, $max): bool
    {
        try {
            $this->db->prepare("SELECT hits FROM rate_limits WHERE id = :id AND expires_at > :now");
            $this->db->bind(":id", hash("sha256", "{$action}|{$key}"), \PDO::PARAM_STR);
            $this->db->bind(":now", time(), \PDO::PARAM_INT);
            $this->db->execute();

            return ($this->db->single()->hits ?? 0) >= $max;
        } catch (\PDOException) {
            // The table does not exist before the first attempt
            return false;
        }
    }

    /**
     * Count an attempt
     *
     * This is a single query, so parallel requests are all counted.
     *
     * @param string $id
     *  The id of the counter
     * @param int $seconds
     *  The time until the counter expires
     * @return int
     *  Return the number of attempts
     */
    private function hit($id, $seconds): int
    {
        $now = time();

        $this->db->prepare(
            "INSERT INTO rate_limits (id, hits, expires_at) VALUES (:id, 1, :new_expires)
             ON DUPLICATE KEY UPDATE
             hits = IF(expires_at <= :now_hits, 1, hits + 1),
             expires_at = IF(expires_at <= :now_expires, :next_expires, expires_at)"
        );

        $this->db->bind(":id", $id, \PDO::PARAM_STR);
        $this->db->bind(":new_expires", $now + $seconds, \PDO::PARAM_INT);
        $this->db->bind(":next_expires", $now + $seconds, \PDO::PARAM_INT);
        $this->db->bind(":now_hits", $now, \PDO::PARAM_INT);
        $this->db->bind(":now_expires", $now, \PDO::PARAM_INT);
        $this->db->execute();

        $this->db->prepare("SELECT hits FROM rate_limits WHERE id = :id");
        $this->db->bind(":id", $id, \PDO::PARAM_STR);
        $this->db->execute();

        $hits = (int) ($this->db->single()->hits ?? 1);

        if ($hits === 1) {
            $this->db->exec("DELETE FROM rate_limits WHERE expires_at <= {$now}");
        }

        return $hits;
    }
}
