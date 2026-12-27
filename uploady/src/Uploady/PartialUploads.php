<?php

namespace Uploady;

/**
 * Files that arrive in several parts
 *
 * An upload can go on after a lost connection, and a file can be larger than the limits
 * of PHP. The size of the partial file on the disk shows how much has arrived.
 *
 * @package Uploady
 * @version 3.0.x
 * @author fariscode <farisksa79@gmail.com>
 * @license MIT
 * @link https://github.com/farisc0de/Uploady
 */
class PartialUploads
{
    /**
     * The folder of the partial files inside of the upload folder
     */
    public const FOLDER = 'partial';

    /**
     * Bytes of a part. A lost connection only repeats one part
     */
    private const PART_SIZE = 5 * 1024 * 1024;

    /**
     * Seconds until an upload that nobody continues is deleted
     */
    private const LIFETIME = 24 * 3600;

    /**
     * Seconds after which another upload can take the space of an upload that stopped
     */
    private const INACTIVE = 600;

    /**
     * Uploads that a user can have at the same time
     */
    public const MAX_UPLOADS = 50;

    /**
     * Partial uploads class constructor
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
     * Get the largest part that PHP accepts
     *
     * @return int
     *  Return the size in bytes
     */
    public static function partSize(): int
    {
        $limits = [
            self::PART_SIZE,
            ini_parse_quantity(ini_get('upload_max_filesize')),
            // The request also has some other fields
            ini_parse_quantity(ini_get('post_max_size')) - 16 * 1024,
        ];

        // PHP uses 0 for no limit
        return (int) max(16 * 1024, min(array_filter($limits, fn($limit) => $limit > 0)));
    }

    /**
     * Start an upload
     *
     * @param string $user_id
     *  The id of the owner
     * @param string $name
     *  The name of the file
     * @param int $size
     *  The size of the whole file
     * @param int|null $request_id
     *  The upload request if somebody else sends the file
     * @return string|null
     *  Return the id of the upload, or null if there is not enough space
     */
    public function start($user_id, $name, int $size, ?int $request_id = null): ?string
    {
        $storage = new Storage($this->db, $this->utils);
        $is_guest = $storage->getUsage($user_id)['is_guest'];

        if (!$storage->hasSpace($user_id, $size + $this->getReserved($user_id, $is_guest))) {
            $this->deleteOlderThan(self::INACTIVE, $user_id, $is_guest);

            if (!$storage->hasSpace($user_id, $size + $this->getReserved($user_id, $is_guest))) {
                return null;
            }
        }

        // Other people must not delete the uploads of each other
        $request_id === null && $this->deleteOldest($user_id);

        $id = bin2hex(random_bytes(16));
        $folder = dirname($this->path($id));

        if (!is_dir($folder) && !@mkdir($folder, 0755, true) && !is_dir($folder)) {
            throw new \RuntimeException("The folder {$folder} could not be created");
        }

        if (@file_put_contents($this->path($id), '') === false) {
            throw new \RuntimeException("{$this->path($id)} could not be created");
        }

        $this->db->prepare(
            "INSERT INTO partial_uploads (id, user_id, request_id, is_guest, filename, size, updated_at) VALUES (:id, :user_id, :request_id, :is_guest, :filename, :size, :now)"
        );
        $this->db->bind(":id", $id, \PDO::PARAM_STR);
        $this->db->bind(":user_id", $user_id, \PDO::PARAM_STR);
        $this->db->bind(":request_id", $request_id, $request_id === null ? \PDO::PARAM_NULL : \PDO::PARAM_INT);
        $this->db->bind(":is_guest", (int) $is_guest, \PDO::PARAM_INT);
        $this->db->bind(":filename", $name, \PDO::PARAM_STR);
        $this->db->bind(":size", $size, \PDO::PARAM_INT);
        $this->db->bind(":now", time(), \PDO::PARAM_INT);
        $this->db->execute();

        return $id;
    }

    /**
     * Get an upload
     *
     * @param mixed $id
     *  The id of the upload
     * @param string $user_id
     *  The id of the owner
     * @param int|null $request_id
     *  The upload request if somebody else sends the file
     * @return object|null
     *  Return null if it does not exist or belongs to somebody else
     */
    public function get($id, $user_id, ?int $request_id = null): ?object
    {
        if (!is_string($id) || !preg_match('/^[0-9a-f]{32}$/D', $id)) {
            return null;
        }

        $this->db->prepare("SELECT * FROM partial_uploads WHERE id = :id AND user_id = :user_id AND COALESCE(request_id, 0) = :request_id");
        $this->db->bind(":id", $id, \PDO::PARAM_STR);
        $this->db->bind(":request_id", (int) $request_id, \PDO::PARAM_INT);
        $this->db->bind(":user_id", $user_id, \PDO::PARAM_STR);
        $this->db->execute();
        $upload = $this->db->single() ?: null;

        // The file can be missing, for example after moving the website
        return $upload && ($upload->file_id !== null || is_file($this->path($id))) ? $upload : null;
    }

    /**
     * Get the number of bytes that have arrived
     *
     * @param object $upload
     *  The row of the upload
     * @return int
     */
    public function getOffset($upload): int
    {
        clearstatcache(true, $this->path($upload->id));

        return $upload->file_id !== null ? (int) $upload->size : (int) @filesize($this->path($upload->id));
    }

    /**
     * Add a part to the end of an upload
     *
     * @param object $upload
     *  The row of the upload
     * @param int $offset
     *  The position of the part in the file
     * @param string $part
     *  The path of the part
     * @return bool
     *  Return false if the part does not fit, for example because it has arrived before
     */
    public function append($upload, int $offset, $part): bool
    {
        $lock = $this->lock($upload->id, 10);

        if (!$lock) {
            return false;
        }

        try {
            $length = filesize($part);

            if ($length === 0 || $offset !== $this->getOffset($upload) || $offset + $length > $upload->size) {
                return false;
            }

            $source = fopen($part, 'rb');
            $target = fopen($this->path($upload->id), 'r+b');

            try {
                fseek($target, 0, SEEK_END);

                if (@stream_copy_to_stream($source, $target) !== $length || !fflush($target)) {
                    // For example because the disk is full
                    ftruncate($target, $offset);
                    throw new \RuntimeException("A part of an upload could not be written to {$this->path($upload->id)}");
                }
            } finally {
                fclose($source);
                fclose($target);
            }

            $this->db->prepare("UPDATE partial_uploads SET updated_at = :now WHERE id = :id");
            $this->db->bind(":now", time(), \PDO::PARAM_INT);
            $this->db->bind(":id", $upload->id, \PDO::PARAM_STR);
            $this->db->execute();

            return true;
        } finally {
            $this->unlock($lock);
        }
    }

    /**
     * Check a complete upload and save it as a file
     *
     * This can take longer than the server or the browser waits. The browser asks again
     * then and gets the same file.
     *
     * @param object $upload
     *  The row of the upload
     * @param callable $save
     *  A function that gets the file like in $_FILES and returns the id of the new file
     * @return string|null
     *  Return the id of the file, or null if another request is still working on it
     * @throws RejectedFileException
     *  If the file will never be accepted. The upload is deleted
     */
    public function finish($upload, callable $save): ?string
    {
        if ($upload->file_id !== null) {
            return $upload->file_id;
        }

        $lock = $this->lock($upload->id, 1);

        if (!$lock) {
            return null;
        }

        try {
            // Another request may have finished it while this one waited
            $upload = $this->get($upload->id, $upload->user_id, $upload->request_id === null ? null : (int) $upload->request_id);

            if (!$upload || $upload->file_id !== null) {
                return $upload->file_id ?? null;
            }

            $file_id = $save([
                'name' => $upload->filename,
                'type' => '',
                'tmp_name' => $this->path($upload->id),
                'error' => UPLOAD_ERR_OK,
                'size' => (int) $upload->size,
            ]);

            $this->db->prepare("UPDATE partial_uploads SET file_id = :file_id, updated_at = :now WHERE id = :id");
            $this->db->bind(":file_id", $file_id, \PDO::PARAM_STR);
            $this->db->bind(":now", time(), \PDO::PARAM_INT);
            $this->db->bind(":id", $upload->id, \PDO::PARAM_STR);
            $this->db->execute();
            @unlink($this->path($upload->id));

            return $file_id;
        } catch (RejectedFileException $e) {
            $this->delete($upload->id);

            throw $e;
        } finally {
            $this->unlock($lock);
        }
    }

    /**
     * Delete an upload. A file that is already finished stays
     *
     * @param string $id
     *  The id of the upload
     * @return void
     */
    public function delete($id): void
    {
        $this->db->prepare("DELETE FROM partial_uploads WHERE id = :id");
        $this->db->bind(":id", $id, \PDO::PARAM_STR);
        $this->db->execute();

        @unlink($this->path($id));
        @unlink($this->path($id, 'lock'));
    }

    /**
     * Count the uploads of a request that are not finished
     *
     * @param int $request_id
     *  The id of the upload request
     * @return int
     *  Uploads that stopped are not counted
     */
    public function countRunning(int $request_id): int
    {
        $this->db->prepare("SELECT COUNT(*) AS total FROM partial_uploads WHERE request_id = :id AND file_id IS NULL AND updated_at > :time");
        $this->db->bind(":id", $request_id, \PDO::PARAM_INT);
        $this->db->bind(":time", time() - self::INACTIVE, \PDO::PARAM_INT);
        $this->db->execute();

        return (int) $this->db->single()->total;
    }

    /**
     * Delete the unfinished uploads of a request
     *
     * @param int $request_id
     *  The id of the upload request
     * @return void
     */
    public function deleteByRequest(int $request_id): void
    {
        $this->db->prepare("SELECT id FROM partial_uploads WHERE request_id = :id");
        $this->db->bind(":id", $request_id, \PDO::PARAM_INT);
        $this->db->execute();

        array_map([$this, 'delete'], array_column($this->db->resultset(), 'id'));
    }

    /**
     * Delete the uploads that nobody continued
     *
     * @return void
     */
    public function deleteOld(): void
    {
        $this->deleteOlderThan(self::LIFETIME);

        // Windows can't delete a file while another request uses it
        foreach (glob(dirname($this->path('x')) . '/*') ?: [] as $path) {
            if (@filemtime($path) < time() - self::LIFETIME) {
                @unlink($path);
            }
        }
    }

    /**
     * Get the space that the running uploads will need
     *
     * @param string $user_id
     *  The id of the owner
     * @param bool $is_guest
     *  All guests share their space
     * @return int
     *  Return the size in bytes
     */
    private function getReserved($user_id, bool $is_guest): int
    {
        $this->db->prepare(
            "SELECT COALESCE(SUM(size), 0) AS total FROM partial_uploads WHERE file_id IS NULL AND " . ($is_guest ? "is_guest = 1" : "user_id = :user_id")
        );
        $is_guest || $this->db->bind(":user_id", $user_id, \PDO::PARAM_STR);
        $this->db->execute();

        return (int) $this->db->single()->total;
    }

    /**
     * Delete uploads that did not get a part for some time
     *
     * @param int $seconds
     *  The time
     * @param string|null $user_id
     *  Only delete the uploads of this user
     * @param bool $is_guest
     *  Delete the uploads of all guests instead
     * @return void
     */
    private function deleteOlderThan(int $seconds, $user_id = null, bool $is_guest = false): void
    {
        $owner = $user_id === null ? '' : ' AND file_id IS NULL AND ' . ($is_guest ? 'is_guest = 1' : 'user_id = :user_id');

        $this->db->prepare("SELECT id FROM partial_uploads WHERE updated_at < :time{$owner}");
        $this->db->bind(":time", time() - $seconds, \PDO::PARAM_INT);

        if ($user_id !== null && !$is_guest) {
            $this->db->bind(":user_id", $user_id, \PDO::PARAM_STR);
        }

        $this->db->execute();

        foreach (array_column($this->db->resultset(), 'id') as $id) {
            // A large file can be checked right now
            if ($lock = $this->lock($id, 0)) {
                $this->unlock($lock);
                $this->delete($id);
            }
        }
    }

    /**
     * Make room for a new upload if a user has too many
     *
     * @param string $user_id
     *  The id of the owner
     * @return void
     */
    private function deleteOldest($user_id): void
    {
        $this->db->prepare("SELECT id FROM partial_uploads WHERE user_id = :user_id AND request_id IS NULL ORDER BY updated_at DESC");
        $this->db->bind(":user_id", $user_id, \PDO::PARAM_STR);
        $this->db->execute();

        array_map([$this, 'delete'], array_slice(array_column($this->db->resultset(), 'id'), self::MAX_UPLOADS - 1));
    }

    /**
     * Make sure that only one request works on an upload
     *
     * The lock is another file, because Windows does not let anybody read a locked one.
     *
     * @param string $id
     *  The id of the upload
     * @param int $seconds
     *  The time to wait for the other request
     * @return resource|null
     */
    private function lock($id, int $seconds)
    {
        $lock = @fopen($this->path($id, 'lock'), 'c');

        if (!$lock) {
            return null;
        }

        for ($i = 0; !flock($lock, LOCK_EX | LOCK_NB); $i++) {
            if ($i >= $seconds * 10) {
                fclose($lock);

                return null;
            }

            usleep(100_000);
        }

        return $lock;
    }

    /**
     * Let other requests work on the upload again
     *
     * @param resource $lock
     *  The lock
     * @return void
     */
    private function unlock($lock): void
    {
        flock($lock, LOCK_UN);
        fclose($lock);
    }

    /**
     * Get the path of a partial file
     *
     * @param string $id
     *  The id of the upload
     * @param string $extension
     *  part or lock
     * @return string
     */
    private function path($id, $extension = 'part'): string
    {
        return APP_PATH . UPLOAD_FOLDER . '/' . self::FOLDER . "/{$id}.{$extension}";
    }
}
