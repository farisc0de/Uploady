<?php

namespace Uploady;

/**
 * Links that let people without an account send files to a user
 *
 * @package Uploady
 * @version 3.0.x
 * @author fariscode <farisksa79@gmail.com>
 * @license MIT
 * @link https://github.com/farisc0de/Uploady
 */
class UploadRequests
{
    /**
     * Wrong passwords that a visitor can enter in 15 minutes, and all visitors in an hour
     */
    private const VISITOR_ATTEMPTS = 10;
    private const REQUEST_ATTEMPTS = 100;

    /**
     * Upload requests class constructor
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
     * Check if users can receive files with a link
     *
     * @param array $settings
     *  The website settings
     * @return bool
     */
    public static function isEnabled(array $settings): bool
    {
        // The setting is missing if the database could not be upgraded
        return ($settings['requests_status'] ?? 0) == 1;
    }

    /**
     * Read the form of a request
     *
     * @param array $fields
     *  title, message, until and max_files
     * @return array|null
     *  Return the values for the database, or null if one is not valid
     */
    public static function parse(array $fields): ?array
    {
        $text = fn($key) => is_string($fields[$key] ?? null) ? trim($fields[$key]) : '';
        $title = Comments::clean(preg_replace('/\s+/', ' ', $text('title')));
        $until = $text('until');
        $max_files = $text('max_files');
        $day = $until === '' ? null : \DateTime::createFromFormat('!Y-m-d', $until);
        $is_valid = $title !== '' && mb_strlen($title) <= 100
            && ($day === null || ($day && $day->format('Y-m-d') === $until && $day->setTime(23, 59, 59)->getTimestamp() > time()))
            && preg_match('/^\d{0,5}$/D', $max_files);

        return !$is_valid ? null : [
            'title' => $title,
            'message' => mb_substr(Comments::clean($text('message')), 0, 2000),
            'expires_at' => $day?->getTimestamp(),
            'max_files' => (int) $max_files,
        ];
    }

    /**
     * Create a request or change it
     *
     * @param int $user_id
     *  The id of the account
     * @param array $values
     *  The values of parse()
     * @param string|null $password
     *  A new password, an empty text to remove it, or null to keep it
     * @param int|null $id
     *  The id of the request, or null for a new one
     * @return void
     */
    public function save(int $user_id, array $values, $password, ?int $id = null): void
    {
        $columns = $values;

        if ($password !== null) {
            $columns['password'] = $password === '' ? null : password_hash($password, PASSWORD_BCRYPT);
        }

        if ($id === null) {
            $columns += ['code' => ShortLinks::randomCode(), 'user_id' => $user_id, 'created_at' => time()];
            $names = array_keys($columns);
            $this->db->prepare(sprintf('INSERT INTO upload_requests (%s) VALUES (:%s)', implode(', ', $names), implode(', :', $names)));
        } else {
            $this->db->prepare(sprintf(
                'UPDATE upload_requests SET %s WHERE id = :id AND user_id = :user_id',
                implode(', ', array_map(fn($name) => "{$name} = :{$name}", array_keys($columns)))
            ));
            $columns += ['id' => $id, 'user_id' => $user_id];
        }

        foreach ($columns as $name => $value) {
            $this->db->bind(":{$name}", $value, match (true) {
                $value === null => \PDO::PARAM_NULL,
                is_int($value) => \PDO::PARAM_INT,
                default => \PDO::PARAM_STR,
            });
        }

        $this->db->execute();
    }

    /**
     * Get all requests of a user
     *
     * @param int $user_id
     *  The id of the account
     * @return array
     */
    public function getAll(int $user_id): array
    {
        $this->db->prepare("SELECT *, 1 AS is_active FROM upload_requests WHERE user_id = :user_id ORDER BY id DESC");
        $this->db->bind(":user_id", $user_id, \PDO::PARAM_INT);
        $this->db->execute();

        return $this->db->resultset();
    }

    /**
     * Get a request of a user
     *
     * @param mixed $id
     *  The id of the request
     * @param int $user_id
     *  The id of the account
     * @return object|null
     */
    public function get($id, int $user_id): ?object
    {
        $this->db->prepare("SELECT *, 1 AS is_active FROM upload_requests WHERE id = :id AND user_id = :user_id");
        $this->db->bind(":id", is_scalar($id) ? (int) $id : 0, \PDO::PARAM_INT);
        $this->db->bind(":user_id", $user_id, \PDO::PARAM_INT);
        $this->db->execute();

        return $this->db->single() ?: null;
    }

    /**
     * Find the request of a link
     *
     * @param mixed $code
     *  The code from the address
     * @return object|null
     *  Return the row with owner_id, username, role and is_active of the user
     */
    public function findByCode($code): ?object
    {
        if (!is_string($code) || !preg_match('/^[a-zA-Z0-9]{10}$/D', $code)) {
            return null;
        }

        $this->db->prepare(
            "SELECT upload_requests.*, users.user_id AS owner_id, users.username, users.role, users.is_active
             FROM upload_requests JOIN users ON users.id = upload_requests.user_id WHERE code = :code"
        );
        $this->db->bind(":code", $code, \PDO::PARAM_STR);
        $this->db->execute();

        return $this->db->single() ?: null;
    }

    /**
     * Get the link of a request
     *
     * @param object $request
     *  The row of the request
     * @return string
     */
    public function getLink($request): string
    {
        return $this->utils->siteUrl("/?r={$request->code}");
    }

    /**
     * Get the status of a request
     *
     * @param object $request
     *  The row of the request
     * @return string
     *  Return open, closed, expired or full
     */
    public static function getStatus($request): string
    {
        return match (true) {
            !$request->is_open || !$request->is_active => 'closed',
            $request->expires_at !== null && $request->expires_at < time() => 'expired',
            $request->max_files > 0 && $request->received >= $request->max_files => 'full',
            default => 'open',
        };
    }

    /**
     * Open or close a request
     *
     * @param object $request
     *  The row of the request
     * @param bool $is_open
     *  The new status
     * @return void
     */
    public function setOpen($request, bool $is_open): void
    {
        $this->run("UPDATE upload_requests SET is_open = " . (int) $is_open . " WHERE id = :id", (int) $request->id);

        if (!$is_open) {
            (new PartialUploads($this->db, $this->utils))->deleteByRequest((int) $request->id);
        }
    }

    /**
     * Delete a request. The files stay
     *
     * @param object $request
     *  The row of the request
     * @return void
     */
    public function delete($request): void
    {
        $this->run("DELETE FROM upload_requests WHERE id = :id", (int) $request->id);
        $this->run("UPDATE files SET request_id = NULL WHERE request_id = :id", (int) $request->id);
        (new PartialUploads($this->db, $this->utils))->deleteByRequest((int) $request->id);
    }

    /**
     * Delete all requests of an account
     *
     * @param int $user_id
     *  The id of the account
     * @return void
     */
    public function deleteByUser(int $user_id): void
    {
        try {
            array_map([$this, 'delete'], $this->getAll($user_id));
        } catch (\PDOException $e) {
            // The table is missing if the database could not be upgraded
            error_log("Uploady could not delete upload requests: " . $e->getMessage());
        }
    }

    /**
     * Take the place of a file before it is saved
     *
     * This is a single query, so parallel uploads can't exceed the limit.
     *
     * @param object $request
     *  The row of the request
     * @return bool
     *  Return false if the request is closed or has enough files
     */
    public function claim($request): bool
    {
        $this->run(
            "UPDATE upload_requests SET received = received + 1 WHERE id = :id AND is_open = 1 AND (max_files = 0 OR received < max_files)",
            (int) $request->id
        );

        return $this->db->rowCount() === 1;
    }

    /**
     * Give the place back if the file could not be saved
     *
     * @param object $request
     *  The row of the request
     * @return void
     */
    public function release($request): void
    {
        $this->run("UPDATE upload_requests SET received = received - 1 WHERE id = :id AND received > 0", (int) $request->id);
    }

    /**
     * Remember which request a file belongs to
     *
     * @param object $request
     *  The row of the request
     * @param string $file_id
     *  The id of the file
     * @param string $sender
     *  The name that the sender entered
     * @return void
     */
    public function addFile($request, $file_id, $sender): void
    {
        $this->db->prepare("UPDATE files SET request_id = :id, sender = :sender WHERE file_id = :file_id");
        $this->db->bind(":id", (int) $request->id, \PDO::PARAM_INT);
        $this->db->bind(":sender", $sender, \PDO::PARAM_STR);
        $this->db->bind(":file_id", $file_id, \PDO::PARAM_STR);
        $this->db->execute();
    }

    /**
     * Prepare the name of the sender
     *
     * @param mixed $name
     *  The name that was entered
     * @return string
     */
    public static function cleanSender($name): string
    {
        return mb_substr(Comments::clean(is_string($name) ? preg_replace('/\s+/', ' ', $name) : ''), 0, 100);
    }

    /**
     * Check if this visitor has to enter the password
     *
     * @param object $request
     *  The row of the request
     * @return bool
     */
    public function isLocked($request): bool
    {
        return $request->password !== null
            && !hash_equals(hash('sha256', $request->password), $_SESSION['requests'][$request->id] ?? '');
    }

    /**
     * Open a request with its password
     *
     * @param object $request
     *  The row of the request
     * @param string $password
     *  The password that was entered
     * @param string $visitor
     *  The IP address of the visitor
     * @return bool|null
     *  Return null if there were too many wrong passwords
     */
    public function unlock($request, $password, $visitor): ?bool
    {
        $limiter = new RateLimiter($this->db);

        if (
            $limiter->isReached('request_visitor', "{$visitor}|{$request->id}", self::VISITOR_ATTEMPTS) ||
            $limiter->isReached('request_password', $request->id, self::REQUEST_ATTEMPTS)
        ) {
            return null;
        }

        if (!password_verify($password, (string) $request->password)) {
            $limiter->allow('request_visitor', "{$visitor}|{$request->id}", self::VISITOR_ATTEMPTS, 900);
            $limiter->allow('request_password', $request->id, self::REQUEST_ATTEMPTS);

            return false;
        }

        $_SESSION['requests'][$request->id] = hash('sha256', $request->password);

        return true;
    }

    /**
     * Run a query for one request
     *
     * @param string $query
     *  The SQL code
     * @param int $id
     *  The id of the request
     * @return void
     */
    private function run($query, int $id): void
    {
        $this->db->prepare($query);
        $this->db->bind(":id", $id, \PDO::PARAM_INT);
        $this->db->execute();
    }
}
