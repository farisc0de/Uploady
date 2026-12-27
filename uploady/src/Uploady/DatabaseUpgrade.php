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
    private const VERSION = 20;

    /**
     * The first version with all texts in UTF-8
     */
    public const UTF8_VERSION = 12;

    /**
     * Tables that the installer creates
     */
    private const FIRST_TABLES = ['users', 'files', 'settings', 'pages', 'languages', 'pages_translation', 'roles'];

    /**
     * JSON data that has no special characters
     */
    private const ASCII_COLUMNS = ['file_data', 'file_settings', 'user_data'];

    /**
     * Seconds until visitors cause another attempt after a failed one
     */
    private const RETRY_AFTER = 300;

    /**
     * Columns that are missing in older versions
     */
    private const COLUMNS = [
        'users' => ['session_version' => "INT UNSIGNED NOT NULL DEFAULT 0"],
        'pages' => ['in_menu' => "TINYINT(1) NOT NULL DEFAULT 0"],
        'files' => [
            // The upload request and the name of the person who sent the file
            'request_id' => "INT UNSIGNED NULL",
            'sender' => "VARCHAR(100) CHARACTER SET utf8mb4 NULL",
            'is_banned' => "TINYINT(1) NOT NULL DEFAULT 0",
            'size' => "BIGINT UNSIGNED NOT NULL DEFAULT 0",
            // Capital letters are different codes
            'short_code' => "CHAR(10) CHARACTER SET ascii COLLATE ascii_bin NULL UNIQUE",
            'tags' => "TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL",
            // The database fills these from the JSON data, so lists do not have to read all of it
            'filename' => "VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci
                AS (LEFT(IF(JSON_VALID(file_data), JSON_UNQUOTE(JSON_EXTRACT(file_data, '$.filename')), ''), 255)) VIRTUAL",
            'has_password' => "TINYINT(1) AS (file_settings LIKE '%\"password\":%') VIRTUAL",
            'can_expire' => "TINYINT(1)
                AS (file_settings NOT LIKE '%\"days\":0%' OR file_settings LIKE '%\"limit_reached_at\"%') VIRTUAL",
            // Texts, because old rows can have values that are not numbers
            'expiry_days' => "VARCHAR(20) CHARACTER SET utf8mb4
                AS (LEFT(IF(JSON_VALID(file_settings), JSON_UNQUOTE(JSON_EXTRACT(file_settings, '$.delete_at.days')), ''), 20)) VIRTUAL",
            'limit_reached_at' => "VARCHAR(20) CHARACTER SET utf8mb4
                AS (LEFT(IF(JSON_VALID(file_settings), JSON_UNQUOTE(JSON_EXTRACT(file_settings, '$.limit_reached_at')), ''), 20)) VIRTUAL",
            'country' => "VARCHAR(10) CHARACTER SET utf8mb4
                AS (LEFT(IF(JSON_VALID(user_data), JSON_UNQUOTE(JSON_EXTRACT(user_data, '$.country')), ''), 10)) VIRTUAL",
        ],
        'roles' => [
            'storage_limit' => "VARCHAR(150) NOT NULL DEFAULT ''",
            'max_days' => "INT UNSIGNED NOT NULL DEFAULT 0",
        ],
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
        'custom_code' => "id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            type VARCHAR(10) NOT NULL,
            code MEDIUMTEXT NOT NULL,
            username VARCHAR(25) NOT NULL,
            is_draft TINYINT(1) NOT NULL,
            created_at INT UNSIGNED NOT NULL,
            INDEX (type, is_draft)",
        'upload_requests' => "id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            code CHAR(10) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
            user_id INT NOT NULL,
            title VARCHAR(100) NOT NULL,
            message TEXT NOT NULL,
            password VARCHAR(255) NULL,
            expires_at INT UNSIGNED NULL,
            max_files INT UNSIGNED NOT NULL DEFAULT 0,
            received INT UNSIGNED NOT NULL DEFAULT 0,
            is_open TINYINT(1) NOT NULL DEFAULT 1,
            created_at INT UNSIGNED NOT NULL,
            INDEX (user_id)",
        'partial_uploads' => "id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
            user_id VARCHAR(100) NOT NULL,
            request_id INT UNSIGNED NULL,
            is_guest TINYINT(1) NOT NULL,
            filename VARCHAR(255) NOT NULL,
            size BIGINT UNSIGNED NOT NULL,
            file_id VARCHAR(100) NULL,
            updated_at INT UNSIGNED NOT NULL,
            INDEX (user_id),
            INDEX (updated_at)",
        'backup_codes' => "id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            code_hash CHAR(64) NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE (user_id, code_hash)",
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
        // The charts of the dashboard only have to read this index
        ['files', ['uploaded_at', 'country', 'size'], 'file_chart'],
        ['files', ['downloads']],
        ['files', ['request_id']],
        ['files', ['can_expire', 'user_id']],
        ['files', ['can_expire', 'uploaded_at', 'expiry_days', 'limit_reached_at'], 'file_expiry'],
        ['files', ['tags(20)', 'user_id'], 'file_tags'],
        // Searches and filters only have to read this index
        ['files', ['user_id', 'uploaded_at', 'filename', 'downloads', 'is_banned', 'has_password'], 'file_list'],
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

        // The upgrade needs UTF-8. If it fails, the texts are still in the old encoding
        $is_utf8 = ($settings['db_version'] ?? 0) >= self::UTF8_VERSION;
        $old_charset = $this->value('SELECT @@character_set_client');
        $is_utf8 || $this->db->connect(true);

        // Only one request does the upgrade
        if ($this->value("SELECT GET_LOCK('uploady_upgrade', " . ($is_admin ? 30 : 0) . ")") != 1) {
            $is_utf8 || $this->db->connect(false);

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

                // Other visitors must not see texts in both encodings
                $this->db->exec('START TRANSACTION');
                $this->updateRows($version, $old_charset);
                $this->saveSetting('db_version', self::VERSION);
                $this->db->exec("DELETE FROM settings WHERE setting_key = 'db_upgrade_failed'");
                $this->db->exec('COMMIT');
            }

            $is_utf8 = true;

            return true;
        } catch (\PDOException $e) {
            $this->db->exec('ROLLBACK');
            $this->error = $e->getMessage();
            error_log("Uploady could not upgrade the database: {$this->error}");
            $this->saveSetting('db_upgrade_failed', time());

            return false;
        } finally {
            $this->value("SELECT RELEASE_LOCK('uploady_upgrade')");
            $is_utf8 || $this->db->connect(false);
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
        // This comes first, because some of the new columns depend on the encoding
        $is_old = $this->hasOldCharset();
        $queries = $is_old
            ? array_map(fn($table) => "ALTER TABLE {$table} CONVERT TO CHARACTER SET utf8mb4", self::FIRST_TABLES)
            : [];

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

        // The first queries also change these columns, but capital letters matter in them
        foreach (['short_code' => 'ascii_bin', 'tags' => 'utf8mb4_bin'] as $column => $collation) {
            if ($this->exists('columns', "table_name = 'files' AND column_name = '{$column}'" . ($is_old ? '' : " AND collation_name <> '{$collation}'"))) {
                $queries[] = "ALTER TABLE files MODIFY {$column} " . str_replace(' UNIQUE', '', self::COLUMNS['files'][$column]);
            }
        }

        return $queries;
    }

    /**
     * Check if there are tables that can't store every character
     *
     * They exist if the database was created with an old default of the server. All of
     * them are changed together, because MySQL can't compare different collations.
     *
     * @return bool
     */
    private function hasOldCharset(): bool
    {
        $tables = "'" . implode("', '", self::FIRST_TABLES) . "'";

        return $this->exists('columns', "table_name IN ({$tables}) AND character_set_name <> 'utf8mb4' AND column_name <> 'short_code'");
    }

    /**
     * Get the queries for the indexes that are missing
     *
     * @return array
     */
    private function getIndexChanges(): array
    {
        $queries = [];

        foreach (self::INDEXES as $index) {
            [$table, $columns] = $index;
            $name = $index[2] ?? '';
            // Without the length of a prefix
            $last = strtok(end($columns), '(');
            $position = count($columns);

            if (!$this->exists('statistics', "table_name = '{$table}' AND column_name = '{$last}' AND seq_in_index = {$position}")) {
                $queries[] = "ALTER TABLE {$table} ADD INDEX {$name}(" . implode(', ', $columns) . ")";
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
     * @param string $old_charset
     *  The encoding that older versions used for the connection
     * @return void
     */
    private function updateRows($version, $old_charset): void
    {
        if ($version < self::UTF8_VERSION && !str_starts_with($old_charset, 'utf8')) {
            $this->convertTexts($old_charset);
        }

        if ($version < 3) {
            // Terms, privacy and about were always in the footer
            $this->db->exec("UPDATE pages SET in_menu = 1 WHERE deletable = 0");
        }

        if ($version < 6) {
            $this->saveSetting('log_days', 365);
        }

        if ($version < 20) {
            $this->db->query("SELECT 1 AS is_on FROM settings WHERE setting_key = 'recaptcha_status' AND setting_value = '1'");
            $this->saveSetting('captcha_service', $this->db->resultset() ? 'recaptcha' : 'off');
            $this->saveSetting('turnstile_site_key', '');
            $this->saveSetting('turnstile_secret_key', '');
        }

        if ($version < 19) {
            $this->saveSetting('country_status', 1);
        }

        if ($version < 18) {
            $this->saveSetting('requests_status', 1);
        }

        if ($version < 16) {
            // The first cleanup is in an hour
            $this->saveSetting('last_cleanup', time());
            $this->saveSetting('php_timezone', '');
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
     * Repair texts that were stored with the wrong encoding
     *
     * Uploady sent UTF-8, but the database expected the encoding of the server. So every
     * byte was stored as its own character. The installer always used UTF-8, so there can
     * also be correct texts. They are not valid UTF-8 in the old encoding, or they can't be
     * written in it.
     *
     * @param string $charset
     *  The name of the encoding
     * @return void
     */
    private function convertTexts($charset): void
    {
        $charset = preg_replace('/\W/', '', $charset);

        foreach ([...self::FIRST_TABLES, ...array_keys(self::TABLES)] as $table) {
            $this->db->query(
                "SELECT column_name AS name FROM information_schema.columns WHERE table_schema = DATABASE()
                 AND table_name = '{$table}' AND character_set_name = 'utf8mb4' AND extra NOT LIKE '%GENERATED%'"
            );

            foreach (array_diff(array_column($this->db->resultset(), 'name'), self::ASCII_COLUMNS) as $column) {
                $this->convertColumn($table, $column, $charset);
            }
        }
    }

    /**
     * Repair the texts of a column
     *
     * @param string $table
     *  The name of the table
     * @param string $column
     *  The name of the column
     * @param string $charset
     *  The name of the encoding
     * @return void
     */
    private function convertColumn($table, $column, $charset): void
    {
        $this->db->query(
            "SELECT CAST(`{$column}` AS BINARY) AS old_text, CAST(CONVERT(`{$column}` USING {$charset}) AS BINARY) AS new_text
             FROM {$table} WHERE LENGTH(`{$column}`) <> CHAR_LENGTH(`{$column}`)
             AND CAST(CONVERT(CONVERT(`{$column}` USING {$charset}) USING utf8mb4) AS BINARY) = CAST(`{$column}` AS BINARY)"
        );

        foreach (array_column($this->db->resultset(), 'new_text', 'old_text') as $stored => $original) {
            if (!mb_check_encoding($original, 'UTF-8')) {
                continue;
            }

            $name = $original;

            // The users "müller" and "muller" can't have the same name any more, so the
            // second one gets a number
            for ($number = 2; !$this->replaceText($table, $column, $stored, $original); $number++) {
                if ($table !== 'users' || $column !== 'username') {
                    error_log("Uploady could not convert a value of {$table}.{$column}, because a similar one exists");
                    break;
                }

                $original = mb_substr($name, 0, 20) . $number;
                error_log("Uploady renamed a user to {$original}, because a similar name exists");
            }
        }
    }

    /**
     * Replace a text
     *
     * @param string $table
     *  The name of the table
     * @param string $column
     *  The name of the column
     * @param string $old
     *  The text in the database
     * @param string $new
     *  The new text
     * @return bool
     *  Return false if the text has to be unique and exists already
     */
    private function replaceText($table, $column, $old, $new): bool
    {
        try {
            $this->db->prepare("UPDATE {$table} SET `{$column}` = :new WHERE CAST(`{$column}` AS BINARY) = CAST(:old AS BINARY)");
            $this->db->bind(":new", $new, \PDO::PARAM_STR);
            $this->db->bind(":old", $old, \PDO::PARAM_STR);

            return $this->db->execute();
        } catch (\PDOException $e) {
            if ($e->getCode() !== '23000') {
                throw $e;
            }

            return false;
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
