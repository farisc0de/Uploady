<?php

namespace Uploady;

/**
 * Change the database of older versions after an update
 *
 * @package Uploady
 * @version 3.0.x
 * @author fariscode <farisksa79@gmail.com>
 * @license MIT
 * @link https://github.com/farisc0de/Uploady
 */
class DatabaseUpgrade
{
    /**
     * The version of the database that this code needs
     */
    private const VERSION = 7;

    /**
     * Database upgrade class constructor
     *
     * @param \Uploady\Database $db
     *  An object from the Database class
     * @return void
     */
    public function __construct(private $db)
    {
    }

    /**
     * Upgrade the database if it is older than the code
     *
     * @param array $settings
     *  The website settings
     * @return void
     */
    public function run($settings): void
    {
        if (($settings['db_version'] ?? 0) >= self::VERSION) {
            return;
        }

        // Only one request does the upgrade. The other ones work without it
        if ($this->value("SELECT GET_LOCK('uploady_upgrade', 0)") != 1) {
            return;
        }

        try {
            $version = (int) $this->value("SELECT MAX(setting_value) FROM settings WHERE setting_key = 'db_version'");

            if ($version < 1) {
                $this->addIndex('files', 'file_id');
                $this->addIndex('files', 'user_id');
            }

            if ($version < 2) {
                $this->addIndex('files', 'uploaded_at');
                $this->addIndex('files', 'downloads');
            }

            if ($version < 3 && !$this->hasColumn('pages', 'in_menu')) {
                $this->db->exec("ALTER TABLE pages ADD in_menu TINYINT(1) NOT NULL DEFAULT 0");
                // Terms, privacy and about were always in the footer
                $this->db->exec("UPDATE pages SET in_menu = 1 WHERE deletable = 0");
            }

            if ($version < 4) {
                if (!$this->hasColumn('files', 'is_banned')) {
                    $this->db->exec("ALTER TABLE files ADD is_banned TINYINT(1) NOT NULL DEFAULT 0");
                }

                $this->db->exec("CREATE TABLE IF NOT EXISTS blocked_files (
                    hash CHAR(64) PRIMARY KEY,
                    filename VARCHAR(255) NOT NULL,
                    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
                ) DEFAULT CHARSET=utf8mb4");
            }

            if ($version < 5) {
                $this->db->exec("CREATE TABLE IF NOT EXISTS reports (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    file_id VARCHAR(100) NOT NULL,
                    filename VARCHAR(255) NOT NULL,
                    reporter VARCHAR(255) NOT NULL,
                    type VARCHAR(20) NOT NULL,
                    reason TEXT NOT NULL,
                    result VARCHAR(20) NULL,
                    closed_by VARCHAR(100) NULL,
                    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    closed_at TIMESTAMP NULL,
                    INDEX (file_id),
                    INDEX (closed_at)
                ) DEFAULT CHARSET=utf8mb4");
            }

            if ($version < 6) {
                $this->db->exec("CREATE TABLE IF NOT EXISTS activity_log (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    action VARCHAR(50) NOT NULL,
                    user_id INT NULL,
                    username VARCHAR(255) NOT NULL,
                    subject VARCHAR(255) NOT NULL,
                    changes TEXT NULL,
                    ip_address VARCHAR(100) NOT NULL,
                    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    INDEX (user_id),
                    INDEX (action),
                    INDEX (created_at)
                ) DEFAULT CHARSET=utf8mb4");

                $this->db->exec("DELETE FROM settings WHERE setting_key = 'log_days'");
                $this->db->exec("INSERT INTO settings (setting_key, setting_value) VALUES ('log_days', '365')");
            }

            if ($version < 7) {
                if (!$this->hasColumn('roles', 'storage_limit')) {
                    $this->db->exec("ALTER TABLE roles ADD storage_limit VARCHAR(150) NOT NULL DEFAULT ''");
                }

                if (!$this->hasColumn('files', 'size')) {
                    $this->db->exec("ALTER TABLE files ADD size BIGINT UNSIGNED NOT NULL DEFAULT 0, ADD INDEX user_storage (user_id, size)");
                }

                // Older files only have a text like 1.50 MB
                $size = "CASE WHEN JSON_VALID(file_data) THEN JSON_UNQUOTE(JSON_EXTRACT(file_data, '$.filesize')) END";
                $this->db->exec("UPDATE files SET size = ROUND(CAST(SUBSTRING_INDEX({$size}, ' ', 1) AS DECIMAL(20, 4)) * CASE SUBSTRING_INDEX({$size}, ' ', -1)
                    WHEN 'KB' THEN 1024 WHEN 'MB' THEN 1048576 WHEN 'GB' THEN 1073741824 WHEN 'TB' THEN 1099511627776 ELSE 1 END)
                    WHERE size = 0 AND {$size} REGEXP '^[0-9]+([.][0-9]+)? [KMGT]?B$'");
            }

            if ($version < self::VERSION) {
                $this->db->exec("DELETE FROM settings WHERE setting_key = 'db_version'");
                $this->db->exec("INSERT INTO settings (setting_key, setting_value) VALUES ('db_version', '" . self::VERSION . "')");
            }
        } catch (\PDOException $e) {
            error_log("Uploady could not upgrade the database: " . $e->getMessage());
        } finally {
            $this->value("SELECT RELEASE_LOCK('uploady_upgrade')");
        }
    }

    /**
     * Check if a table has a column
     *
     * @param string $table
     *  The name of the table
     * @param string $column
     *  The name of the column
     * @return bool
     */
    private function hasColumn($table, $column): bool
    {
        return $this->value(
            "SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE()
             AND table_name = '{$table}' AND column_name = '{$column}'"
        ) > 0;
    }

    /**
     * Add an index if the column has none
     *
     * @param string $table
     *  The name of the table
     * @param string $column
     *  The name of the column
     * @return void
     */
    private function addIndex($table, $column): void
    {
        $indexes = $this->value(
            "SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE()
             AND table_name = '{$table}' AND column_name = '{$column}' AND seq_in_index = 1"
        );

        if ($indexes == 0) {
            $this->db->exec("ALTER TABLE {$table} ADD INDEX ({$column})");
        }
    }

    /**
     * Get the first value of a query
     *
     * @param string $query
     *  The query
     * @return mixed
     */
    private function value($query): mixed
    {
        $this->db->query($query);
        $row = (array) ($this->db->resultset()[0] ?? []);

        return reset($row);
    }
}
