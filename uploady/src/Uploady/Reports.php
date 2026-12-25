<?php

namespace Uploady;

/**
 * Store the abuse reports of files
 *
 * A report is open until an admin blocks or deletes the file or dismisses it.
 *
 * @package Uploady
 * @version 3.0.x
 * @author fariscode <farisksa79@gmail.com>
 * @license MIT
 * @link https://github.com/farisc0de/Uploady
 */
class Reports
{
    /**
     * Reports class constructor
     *
     * @param \Uploady\Database $db
     *  An object from the Database class
     * @return void
     */
    public function __construct(private $db)
    {
    }

    /**
     * Add a report
     *
     * @param object $file
     *  The row of the file
     * @param string $reporter
     *  The email address of the visitor
     * @param string $type
     *  copyright, illegal, harmful or other
     * @param string $reason
     *  The text of the visitor
     * @return bool
     *  Return false if the report could not be stored
     */
    public function add($file, $reporter, $type, $reason): bool
    {
        try {
            $this->db->prepare(
                "INSERT INTO reports (file_id, filename, reporter, type, reason, created_at) VALUES (:file_id, :filename, :reporter, :type, :reason, :now)"
            );
            $this->db->bind(":file_id", $file->file_id, \PDO::PARAM_STR);
            // The report must still make sense after the file was deleted
            $this->db->bind(":filename", mb_substr(json_decode($file->file_data)->filename ?? '', 0, 255), \PDO::PARAM_STR);
            $this->db->bind(":reporter", $reporter, \PDO::PARAM_STR);
            $this->db->bind(":type", $type, \PDO::PARAM_STR);
            $this->db->bind(":reason", $reason, \PDO::PARAM_STR);
            // The database can have another timezone
            $this->db->bind(":now", date('Y-m-d H:i:s'), \PDO::PARAM_STR);

            return $this->db->execute();
        } catch (\PDOException $e) {
            // The report is also sent by email
            error_log("Uploady could not store a report: " . $e->getMessage());

            return false;
        }
    }

    /**
     * Count the files with open reports
     *
     * @return int
     */
    public function countOpen(): int
    {
        try {
            $this->db->prepare("SELECT COUNT(DISTINCT file_id) AS total FROM reports WHERE closed_at IS NULL");
            $this->db->execute();

            return (int) $this->db->single()->total;
        } catch (\PDOException) {
            // The table is missing if the database could not be upgraded
            return 0;
        }
    }

    /**
     * Get one page of the open reports
     *
     * @param int $limit
     *  The number of files
     * @param int $offset
     *  The number of files to skip
     * @return array
     *  Return the reports of every file with the file ids as keys
     */
    public function getOpen(int $limit, int $offset): array
    {
        $this->db->prepare(
            "SELECT reports.* FROM reports JOIN (
                SELECT file_id, MAX(id) AS latest FROM reports WHERE closed_at IS NULL
                GROUP BY file_id ORDER BY latest DESC LIMIT {$limit} OFFSET {$offset}
            ) AS page ON page.file_id = reports.file_id
            WHERE reports.closed_at IS NULL ORDER BY page.latest DESC, reports.id DESC"
        );
        $this->db->execute();

        $files = [];

        foreach ($this->db->resultset() as $report) {
            $files[$report->file_id][] = $report;
        }

        return $files;
    }

    /**
     * Count the closed reports
     *
     * @return int
     */
    public function countClosed(): int
    {
        $this->db->prepare("SELECT COUNT(*) AS total FROM reports WHERE closed_at IS NOT NULL");
        $this->db->execute();

        return (int) $this->db->single()->total;
    }

    /**
     * Get one page of the closed reports
     *
     * @param int $limit
     *  The number of reports
     * @param int $offset
     *  The number of reports to skip
     * @return array
     */
    public function getClosed(int $limit, int $offset): array
    {
        $this->db->prepare(
            "SELECT * FROM reports WHERE closed_at IS NOT NULL ORDER BY closed_at DESC, id DESC LIMIT {$limit} OFFSET {$offset}"
        );
        $this->db->execute();

        return $this->db->resultset();
    }

    /**
     * Close all open reports of a file
     *
     * @param string $file_id
     *  The id of the file
     * @param string $result
     *  blocked, deleted or dismissed
     * @param string $admin
     *  The username of the admin
     * @return void
     */
    public function close($file_id, $result, $admin): void
    {
        try {
            $this->db->prepare(
                "UPDATE reports SET result = :result, closed_by = :admin, closed_at = :now WHERE file_id = :file_id AND closed_at IS NULL"
            );
            $this->db->bind(":result", $result, \PDO::PARAM_STR);
            $this->db->bind(":admin", $admin, \PDO::PARAM_STR);
            $this->db->bind(":now", date('Y-m-d H:i:s'), \PDO::PARAM_STR);
            $this->db->bind(":file_id", $file_id, \PDO::PARAM_STR);
            $this->db->execute();
        } catch (\PDOException $e) {
            // Files can also be blocked and deleted without the table
            error_log("Uploady could not close a report: " . $e->getMessage());
        }
    }

    /**
     * Close the reports of all blocked files, because copies are blocked together
     *
     * @param \Uploady\Handler\UploadHandler $handler
     *  An object from the UploadHandler class
     * @param string $admin
     *  The username of the admin
     * @return void
     */
    public function closeBlocked($handler, $admin): void
    {
        try {
            $this->db->prepare("SELECT DISTINCT file_id FROM reports WHERE closed_at IS NULL");
            $this->db->execute();
            $reported = array_column($this->db->resultset(), 'file_id');
        } catch (\PDOException) {
            // The table is missing if the database could not be upgraded
            return;
        }

        foreach ($reported as $file_id) {
            if (!empty($handler->getFile($file_id)->is_banned)) {
                $this->close($file_id, 'blocked', $admin);
            }
        }
    }

    /**
     * Get a report
     *
     * @param int $id
     *  The id of the report
     * @return object|null
     */
    public function get(int $id): ?object
    {
        $this->db->prepare("SELECT * FROM reports WHERE id = :id");
        $this->db->bind(":id", $id, \PDO::PARAM_INT);
        $this->db->execute();

        return $this->db->single() ?: null;
    }

    /**
     * Get the latest open report of a file
     *
     * @param string $file_id
     *  The id of the file
     * @return object|null
     */
    public function getOpenByFile($file_id): ?object
    {
        $this->db->prepare("SELECT * FROM reports WHERE file_id = :file_id AND closed_at IS NULL ORDER BY id DESC LIMIT 1");
        $this->db->bind(":file_id", $file_id, \PDO::PARAM_STR);
        $this->db->execute();

        return $this->db->single() ?: null;
    }

    /**
     * Open a dismissed report again
     *
     * @param int $id
     *  The id of the report
     * @return void
     */
    public function reopen(int $id): void
    {
        $this->db->prepare(
            "UPDATE reports SET result = NULL, closed_by = NULL, closed_at = NULL WHERE id = :id AND result = 'dismissed'"
        );
        $this->db->bind(":id", $id, \PDO::PARAM_INT);
        $this->db->execute();
    }

    /**
     * Delete a closed report
     *
     * @param int $id
     *  The id of the report
     * @return void
     */
    public function delete(int $id): void
    {
        $this->db->prepare("DELETE FROM reports WHERE id = :id AND closed_at IS NOT NULL");
        $this->db->bind(":id", $id, \PDO::PARAM_INT);
        $this->db->execute();
    }
}
