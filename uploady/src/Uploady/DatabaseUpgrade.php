<?php

namespace Uploady;

/**
 * Upgrade the database after an update of Uploady
 *
 * The installer creates the first tables. Everything that was added later is here, so
 * new and updated websites get the same database.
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
    private const VERSION = 11;

    /**
     * Seconds until visitors cause another attempt after a failed one
     */
    private const RETRY_AFTER = 300;

    /**
     * Columns that are missing in older versions
     */
    private const COLUMNS = [
        'pages' => ['in_menu' => "TINYINT(1) NOT NULL DEFAULT 0"],
        'files' => [
            'is_banned' => "TINYINT(1) NOT NULL DEFAULT 0",
            'size' => "BIGINT UNSIGNED NOT NULL DEFAULT 0",
            // Capital letters are different codes
            'short_code' => "CHAR(10) CHARACTER SET ascii COLLATE ascii_bin NULL UNIQUE",
            'tags' => "TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL",
        ],
        'roles' => ['storage_limit' => "VARCHAR(150) NOT NULL DEFAULT ''"],
    ];

    /**
     * Tables that are missing in older versions
     */
    private const TABLES = [
        'blocked_files' => "hash CHAR(64) PRIMARY KEY,
            filename VARCHAR(255) NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP",
        'reports' => "id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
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
            INDEX (closed_at)",
        'comments' => "id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            file_id VARCHAR(100) NOT NULL,
            user_id INT NOT NULL,
            text TEXT NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX (file_id),
            INDEX (user_id)",
        'activity_log' => "id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            action VARCHAR(50) NOT NULL,
            user_id INT NULL,
            username VARCHAR(255) NOT NULL,
            subject VARCHAR(255) NOT NULL,
            changes TEXT NULL,
            ip_address VARCHAR(100) NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX (user_id),
            INDEX (action),
            INDEX (created_at)",
    ];

    /**
     * Indexes that make large websites faster. Everything also works without them
     */
    private const INDEXES = [
        ['files', ['file_id']],
        ['files', ['user_id', 'size']],
        ['files', ['uploaded_at']],
        ['files', ['downloads']],
    ];

    /**
     * The message of the database if the upgrade failed
     *
     * @var string
     */
    private $error = '';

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
     * @param bool $is_admin
     *  Admins wait for an upgrade that is running and always cause a new attempt.
     *  Visitors do not, because the website also works without the upgrade
     * @return bool
     *  Return false if the database is not ready
     */
    public function run($settings, $is_admin = false): bool
    {
        if (($settings['db_version'] ?? 0) >= self::VERSION) {
            return true;
        }

        if (!$is_admin && ($settings['db_upgrade_failed'] ?? 0) > time() - self::RETRY_AFTER) {
            return false;
        }

        // Only one request does the upgrade
        if ($this->value("SELECT GET_LOCK('uploady_upgrade', " . ($is_admin ? 30 : 0) . ")") != 1) {
            return false;
        }

        // Large tables take some time, and half an upgrade would have to start again
        ignore_user_abort(true);
        set_time_limit(0);

        try {
            $version = (int) $this->value("SELECT MAX(setting_value) FROM settings WHERE setting_key = 'db_version'");

            if ($version < self::VERSION) {
                // Connections stay open, and they only notice new permissions after this
                $this->db->exec('USE `' . str_replace('`', '``', DB_NAME) . '`');

                array_map([$this->db, 'exec'], $this->getTableChanges());
                $this->addIndexes();
                $this->updateRows($version);
                $this->saveSetting('db_version', self::VERSION);
                $this->db->exec("DELETE FROM settings WHERE setting_key = 'db_upgrade_failed'");
            }

            return true;
        } catch (\PDOException $e) {
            $this->error = $e->getMessage();
            error_log("Uploady could not upgrade the database: {$this->error}");
            $this->saveSetting('db_upgrade_failed', time());

            return false;
        } finally {
            $this->value("SELECT RELEASE_LOCK('uploady_upgrade')");
        }
    }

    /**
     * Get the message of the database
     *
     * @return string
     *  Return an empty text if another request is still doing the upgrade
     */
    public function getError(): string
    {
        return $this->error;
    }

    /**
     * Get the SQL code that is still needed, so an admin can run it by hand
     *
     * @return string
     */
    public function getSql(): string
    {
        return implode("\n", array_map(
            fn($query) => preg_replace('/\s+/', ' ', $query) . ';',
            [...$this->getTableChanges(), ...$this->getIndexChanges()]
        ));
    }

    /**
     * Get the queries for the tables and columns that are missing
     *
     * This looks at the database and not at its version, because an admin can have
     * added some of them by hand.
     *
     * @return array
     */
    private function getTableChanges(): array
    {
        $queries = [];

        foreach (self::COLUMNS as $table => $columns) {
            foreach ($columns as $column => $type) {
                if (!$this->exists('columns', "table_name = '{$table}' AND column_name = '{$column}'")) {
                    $queries[] = "ALTER TABLE {$table} ADD {$column} {$type}";
                }
            }
        }

        foreach (self::TABLES as $table => $columns) {
            if (!$this->exists('tables', "table_name = '{$table}'")) {
                $queries[] = "CREATE TABLE {$table} ({$columns}) DEFAULT CHARSET=utf8mb4";
            }
        }

        return $queries;
    }

    /**
     * Get the queries for the indexes that are missing
     *
     * @return array
     */
    private function getIndexChanges(): array
    {
        $queries = [];

        foreach (self::INDEXES as [$table, $columns]) {
            $last = end($columns);
            $position = count($columns);

            if (!$this->exists('statistics', "table_name = '{$table}' AND column_name = '{$last}' AND seq_in_index = {$position}")) {
                $queries[] = "ALTER TABLE {$table} ADD INDEX (" . implode(', ', $columns) . ")";
            }
        }

        return $queries;
    }

    /**
     * Add the indexes that are missing
     *
     * @return void
     */
    private function addIndexes(): void
    {
        foreach ($this->getIndexChanges() as $query) {
            try {
                $this->db->exec($query);
            } catch (\PDOException $e) {
                error_log("Uploady could not add an index: " . $e->getMessage());
            }
        }
    }

    /**
     * Fill the new columns and settings
     *
     * @param int $version
     *  The version of the database before the upgrade
     * @return void
     */
    private function updateRows($version): void
    {
        if ($version < 3) {
            // Terms, privacy and about were always in the footer
            $this->db->exec("UPDATE pages SET in_menu = 1 WHERE deletable = 0");
        }

        if ($version < 6) {
            $this->saveSetting('log_days', 365);
        }

        if ($version < 11) {
            $this->saveSetting('comments_status', 1);
        }

        if ($version < 10) {
            // The share buttons of Uploady replace ShareThis, which collected data about
            // visitors
            $this->db->exec("DELETE FROM settings WHERE setting_key IN ('sharethis_status', 'sharethis_code')");
            $this->saveSetting('sharing_status', 1);
        }

        if ($version < 8) {
            // Empty for the color of the design
            $this->saveSetting('brand_color', '');

            // Files whose name was not UTF-8 were stored without any data. Nobody could
            // open them, but now they can be seen and deleted
            $this->db->exec("UPDATE files SET file_data = JSON_OBJECT('filename', '?', 'filehash', '', 'filesize', '0 B', 'filetype', '')
                WHERE file_data IS NULL OR NOT JSON_VALID(file_data)");
        }

        if ($version < 7) {
            // Older files only have a text like 1.50 MB
            $size = "CASE WHEN JSON_VALID(file_data) THEN JSON_UNQUOTE(JSON_EXTRACT(file_data, '$.filesize')) END";
            $this->db->exec("UPDATE files SET size = ROUND(CAST(SUBSTRING_INDEX({$size}, ' ', 1) AS DECIMAL(20, 4)) * CASE SUBSTRING_INDEX({$size}, ' ', -1)
                WHEN 'KB' THEN 1024 WHEN 'MB' THEN 1048576 WHEN 'GB' THEN 1073741824 WHEN 'TB' THEN 1099511627776 ELSE 1 END)
                WHERE size = 0 AND {$size} REGEXP '^[0-9]+([.][0-9]+)? [KMGT]?B$'");
        }
    }

    /**
     * Add a setting or replace it
     *
     * @param string $key
     *  The name of the setting
     * @param string|int $value
     *  The value. It must not come from a visitor
     * @return void
     */
    private function saveSetting($key, string|int $value): void
    {
        $this->db->exec("DELETE FROM settings WHERE setting_key = '{$key}'");
        $this->db->exec("INSERT INTO settings (setting_key, setting_value) VALUES ('{$key}', '{$value}')");
    }

    /**
     * Check if the database has a table, a column or an index
     *
     * @param string $view
     *  tables, columns or statistics
     * @param string $condition
     *  The SQL condition
     * @return bool
     */
    private function exists($view, $condition): bool
    {
        return $this->value("SELECT COUNT(*) FROM information_schema.{$view} WHERE table_schema = DATABASE() AND {$condition}") > 0;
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
