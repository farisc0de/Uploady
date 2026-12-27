<?php

namespace Uploady;

/**
 * Answer the requests of an upload in several parts
 *
 * step=start   name, size, resume (an earlier id)   -> id, offset
 * step=send    id, offset, part                     -> offset
 * step=finish  id                                   -> the file, or 202 if it is still checked
 * step=cancel  id
 *
 * 404: the upload does not exist any more, 409: the part does not fit at this offset,
 * 413: the part is too large for the server, 500: try again
 *
 * @package Uploady
 * @version 3.0.x
 * @author fariscode <farisksa79@gmail.com>
 * @license MIT
 * @link https://github.com/farisc0de/Uploady
 */
class PartUpload
{
    /**
     * The unfinished uploads
     *
     * @var PartialUploads
     */
    private PartialUploads $uploads;

    /**
     * The links that let other people upload
     *
     * @var UploadRequests
     */
    private UploadRequests $requests;

    /**
     * Part upload class constructor
     *
     * @param \Uploady\Database $db
     *  An object from the Database class
     * @param \Uploady\Utils $utils
     *  An object from the Utils class
     * @param \Uploady\Role $role
     *  An object from the Role class
     * @param array $settings
     *  The website settings
     * @param array $lang
     *  The texts of the language
     * @param string $owner
     *  The id of the user who gets the file
     * @param int $role_id
     *  The role of this user
     * @param object|null $request
     *  The row of the upload request if somebody else sends the file
     * @return void
     */
    public function __construct(
        private $db,
        private $utils,
        private $role,
        private array $settings,
        private array $lang,
        private string $owner,
        private int $role_id,
        private ?object $request = null
    ) {
        $this->uploads = new PartialUploads($db, $utils);
        $this->requests = new UploadRequests($db, $utils);
    }

    /**
     * Do a step, send the answer and stop
     *
     * @param bool $has_account
     *  Guests do not see the used storage
     * @return never
     */
    public function run(bool $has_account = false): never
    {
        header("Content-type: application/json; charset=UTF-8");
        header("Cache-Control: no-store");

        [$status, $answer] = $this->answer($has_account);

        http_response_code($status);
        echo json_encode(is_string($answer) ? ['error' => $this->lang['general'][$answer] ?? $answer] : $answer);
        exit;
    }

    /**
     * Get the answer
     *
     * @param bool $has_account
     *  Guests do not see the used storage
     * @return array
     *  Return the HTTP status, and the data or the name of an error text
     */
    private function answer(bool $has_account): array
    {
        if (FileTypes::isRequestTooLarge() || ($_FILES['part']['error'] ?? null) === UPLOAD_ERR_INI_SIZE) {
            return [413, 'file_is_too_large'];
        }

        $step = $_POST['step'] ?? '';

        try {
            if ($step === 'start') {
                return $this->start();
            }

            $upload = $this->uploads->get($_POST['id'] ?? null, $this->owner, $this->requestId());

            return !$upload ? [404, 'upload_failed'] : match ($step) {
                'send' => $this->send($upload),
                'finish' => $this->finish($upload, $has_account),
                'cancel' => $this->cancel($upload),
                default => [400, 'upload_failed'],
            };
        } catch (StorageFullException $e) {
            // The sender should not learn how much space the user has
            return [400, $this->request ? 'request_no_space' : $e->getMessage()];
        } catch (\Exception $e) {
            // Only the last step has messages for the user
            if ($step === 'finish' && $e instanceof \RuntimeException && !$e instanceof \PDOException) {
                return [400, $e->getMessage()];
            }

            error_log("Uploady could not save a file: " . $e->getMessage());

            return [500, 'upload_failed'];
        }
    }

    /**
     * Start an upload or continue an earlier one
     *
     * @return array
     */
    private function start(): array
    {
        $upload = $this->uploads->get($_POST['resume'] ?? null, $this->owner, $this->requestId());
        $name = FileTypes::cleanFilename(is_string($_POST['name'] ?? null) ? $_POST['name'] : '');
        $size = is_string($_POST['size'] ?? null) && preg_match('/^\d{1,15}$/D', $_POST['size']) ? (int) $_POST['size'] : 0;

        if ($upload && (int) $upload->size === $size && $upload->filename === $name && $upload->file_id === null) {
            return [200, ['id' => $upload->id, 'offset' => $this->uploads->getOffset($upload)]];
        }

        // The whole file is checked again at the end, but nobody should wait for it
        $error = match (true) {
            $size === 0 => 'file_is_empty',
            mb_strlen($name) > 255 || !in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), FileTypes::extensions(), true) => 'file_type_is_not_allowed',
            $size > Storage::toBytes($this->role->get($this->role_id)->size_limit ?? MAX_SIZE) => 'file_is_too_large',
            default => $this->request ? $this->getRequestError() : null,
        };

        if ($error) {
            return [400, $error];
        }

        $id = $this->uploads->start($this->owner, $name, $size, $this->requestId());

        if ($id === null) {
            throw new StorageFullException((new Storage($this->db, $this->utils))->getError($this->owner, $this->lang));
        }

        return [200, ['id' => $id, 'offset' => 0]];
    }

    /**
     * Check if the upload request accepts another file
     *
     * @return string|null
     *  Return the name of the error text
     */
    private function getRequestError(): ?string
    {
        $running = $this->uploads->countRunning($this->requestId());
        $visitor = (new DataCollection())->collectIP();

        return match (true) {
            UploadRequests::getStatus($this->request) !== 'open',
            $this->request->max_files > 0 && $this->request->received + $running >= $this->request->max_files => 'request_no_more_files',
            $running >= PartialUploads::MAX_UPLOADS,
            !(new RateLimiter($this->db))->allow('request_upload', $visitor, 300) => 'request_too_many_uploads',
            default => null,
        };
    }

    /**
     * Add a part
     *
     * @param object $upload
     *  The row of the upload
     * @return array
     */
    private function send($upload): array
    {
        $is_added = ($_FILES['part']['error'] ?? null) === UPLOAD_ERR_OK
            && $this->uploads->append($upload, (int) ($_POST['offset'] ?? -1), $_FILES['part']['tmp_name']);

        return [$is_added ? 200 : 409, ['offset' => $this->uploads->getOffset($upload)]];
    }

    /**
     * Check and save the complete file
     *
     * @param object $upload
     *  The row of the upload
     * @param bool $has_account
     *  Guests do not see the used storage
     * @return array
     */
    private function finish($upload, bool $has_account): array
    {
        if ($this->uploads->getOffset($upload) !== (int) $upload->size) {
            return [409, ['offset' => $this->uploads->getOffset($upload)]];
        }

        // The work goes on if the browser or the server does not wait any longer
        ignore_user_abort(true);
        set_time_limit(0);

        $uploader = new Uploader($this->db, $this->utils, $this->role, $this->settings, $this->lang);
        $save = fn($file) => $uploader->save($file, $this->owner, $this->role_id);
        $file_id = $this->uploads->finish($upload, $this->request ? fn($file) => $this->saveForRequest($file, $save) : $save);

        if ($file_id === null) {
            return [202, ['status' => 'checking']];
        }

        $file = $uploader->getResponse($file_id, $has_account);

        // The sender must not get links to change the file
        if ($file && $this->request) {
            $file = ['filename' => $file['filename'], 'filesize' => $file['filesize']];
        }

        return $file ? [200, $file] : [404, 'upload_failed'];
    }

    /**
     * Save a file that somebody sent with a link
     *
     * @param array $file
     *  The file like in $_FILES
     * @param callable $save
     *  A function that saves the file and returns its id
     * @return string
     */
    private function saveForRequest(array $file, callable $save): string
    {
        if (!$this->requests->claim($this->request)) {
            throw new RejectedFileException($this->lang['general']['request_no_more_files']);
        }

        try {
            $file_id = $save($file);
        } catch (\Exception $e) {
            $this->requests->release($this->request);

            throw $e;
        }

        $this->requests->addFile($this->request, $file_id, UploadRequests::cleanSender($_POST['sender'] ?? ''));

        return $file_id;
    }

    /**
     * Delete an unfinished upload
     *
     * @param object $upload
     *  The row of the upload
     * @return array
     */
    private function cancel($upload): array
    {
        $this->uploads->delete($upload->id);

        return [200, ['status' => 'canceled']];
    }

    /**
     * Get the id of the upload request
     *
     * @return int|null
     */
    private function requestId(): ?int
    {
        return $this->request ? (int) $this->request->id : null;
    }
}
