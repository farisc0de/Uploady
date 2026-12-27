<?php

namespace Uploady;

/**
 * Delete expired files even if nobody opens them
 *
 * It runs after the request of a visitor, about once an hour, and in
 * bin/delete-expired-files.php for servers with scheduled tasks.
 *
 * @package Uploady
 * @version 3.0.x
 * @author fariscode <farisksa79@gmail.com>
 * @license MIT
 * @link https://github.com/farisc0de/Uploady
 */
class Cleanup
{
    /**
     * Seconds between two runs
     */
    private const INTERVAL = 3600;

    /**
     * Files that one visitor deletes, because some servers let the visitor wait
     */
    private const BATCH = 50;

    /**
     * Cleanup class constructor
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
     * Delete some expired files after this request if it is time to do it
     *
     * @param array $settings
     *  The website settings
     * @return void
     */
    public function runAfterRequest(array $settings): void
    {
        // The dates of the files are in this timezone, but the command line can have another one
        if (isset($settings['php_timezone']) && $settings['php_timezone'] !== date_default_timezone_get()) {
            (new Settings($this->db))->updateSettings(['php_timezone' => date_default_timezone_get()]);
        }

        if (!$this->isDue($settings['last_cleanup'] ?? null)) {
            return;
        }

        register_shutdown_function(function () {
            // The next request of the visitor must not wait for this one
            session_write_close();
            ignore_user_abort(true);

            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            }

            try {
                if (!$this->claim()) {
                    return;
                }

                (new PartialUploads($this->db, $this->utils))->deleteOld();

                if ($this->deleteExpired(self::BATCH) === self::BATCH) {
                    // There are probably more, so the next run is in a minute
                    $this->saveTime(time() - self::INTERVAL + 60);
                }
            } catch (\PDOException $e) {
                error_log("Uploady could not delete expired files: " . $e->getMessage());
            }
        });
    }

    /**
     * Delete all expired files
     *
     * @return int
     *  Return the number of deleted files
     */
    public function run(): int
    {
        $total = 0;

        while ($deleted = $this->deleteExpired(500)) {
            $total += $deleted;
        }

        (new PartialUploads($this->db, $this->utils))->deleteOld();
        $this->saveTime(time());

        return $total;
    }

    /**
     * Check if the last run is long enough ago
     *
     * @param string|null $last
     *  The time of the last run
     * @return bool
     */
    private function isDue($last): bool
    {
        return $last !== null && $last <= time() - self::INTERVAL;
    }

    /**
     * Make sure that only one of several requests does the work
     *
     * @return bool
     *  Return false if another request was faster
     */
    private function claim(): bool
    {
        // All settings are texts. Times have the same length, so they can be compared like this
        $this->db->prepare("UPDATE settings SET setting_value = :now WHERE setting_key = 'last_cleanup' AND setting_value <= :last");
        $this->db->bind(":now", (string) time(), \PDO::PARAM_STR);
        $this->db->bind(":last", (string) (time() - self::INTERVAL), \PDO::PARAM_STR);
        $this->db->execute();

        return $this->db->rowCount() === 1;
    }

    /**
     * Store the time of the last run
     *
     * @param int $time
     *  The time
     * @return void
     */
    private function saveTime(int $time): void
    {
        (new Settings($this->db))->updateSettings(['last_cleanup' => $time]);
    }

    /**
     * Delete some of the expired files
     *
     * @param int $limit
     *  The highest number of files
     * @return int
     *  Return the number of deleted files
     */
    private function deleteExpired(int $limit): int
    {
        // The database only finds candidates. FileAccess has the rules and decides
        $this->db->prepare(
            "SELECT files.file_id FROM (
                SELECT id FROM files WHERE can_expire = 1 AND (
                    (CAST(expiry_days AS UNSIGNED) > 0 AND uploaded_at <= :now - INTERVAL CAST(expiry_days AS UNSIGNED) DAY)
                    OR CAST(limit_reached_at AS UNSIGNED) BETWEEN 1 AND :last
                ) LIMIT {$limit}
            ) AS expired JOIN files ON files.id = expired.id"
        );
        $this->db->bind(":now", date('Y-m-d H:i:s'), \PDO::PARAM_STR);
        $this->db->bind(":last", time() - FileAccess::RESUME_TIME, \PDO::PARAM_INT);
        $this->db->execute();

        $handler = new Handler\UploadHandler($this->db);
        $access = new FileAccess($this->db, $handler, $this->utils);
        $deleted = 0;

        foreach (array_column($this->db->resultset(), 'file_id') as $id) {
            // The owner may have changed the settings a moment ago
            $file = $handler->getFile($id);

            if ($file && $access->deleteIfExpired($file)) {
                $deleted++;
            }
        }

        return $deleted;
    }
}
