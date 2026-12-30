<?php

namespace Uploady;

use Farisc0de\PhpFileUploading\Upload;

/**
 * A class that handles API requests
 *
 * @package Uploady
 * @version 3.0.x
 * @author fariscode <farisksa79@protonmail.com>
 * @license MIT
 * @link https://github.com/farisc0de/Uploady
 */
class API
{
    /**
     * Class constructor
     *
     * @param Upload $gateway
     * @param Role $role
     * @param Localization $localization
     * @param \Farisc0de\PhpFileUploading\Utility $utils
     * @param \Uploady\DataCollection $dataCollection
     * @param \Wolfcast\BrowserDetection $browser
     * @param \Uploady\Handler\UploadHandler $handler
     * @param \Farisc0de\PhpFileUploading\Security\VirusScannerInterface $virusScanner
     * @param \Uploady\BlockedFiles $blockedFiles
     * @param \Uploady\Storage $storage
     * @param \Uploady\ShortLinks $shortLinks
     */
    public function __construct(
        private Upload $gateway,
        private Role $role,
        private Localization $localization,
        private \Farisc0de\PhpFileUploading\Utility $utils,
        private \Uploady\DataCollection $dataCollection,
        private \Wolfcast\BrowserDetection $browser,
        private \Uploady\Handler\UploadHandler $handler,
        private \Farisc0de\PhpFileUploading\Security\VirusScannerInterface $virusScanner,
        private \Uploady\BlockedFiles $blockedFiles,
        private \Uploady\Storage $storage,
        private \Uploady\ShortLinks $shortLinks
    ) {
    }

    /**
     * Process API request
     *
     * @param string $method
     *  Method of request
     * @param null|string $id
     *  ID of file
     * @return void
     *  Return nothing
     */
    public function processRequest(string $method, ?string $id): void
    {
        switch ($method) {
            case "GET":
                $this->handleGetRequest($id);
                break;
            case 'POST':
                $this->handlePostRequest();
                break;
            default:
                $this->respondMethodNotAllowed(["POST"]);
                break;
        }
    }

    private function handleGetRequest(?string $id): void
    {
        $lang = $this->localization->loadLangauge("en");

        $file = $this->handler->getFile($id);

        if (!$file || !empty($file->is_banned)) {
            $this->respondNotFound($id ?? "");
            exit();
        }

        // The download page shows nothing about it either
        if (isset(json_decode($file->file_settings, true)['password'])) {
            http_response_code(403);
            echo json_encode(["error" => $lang["general"]['file_locked']]);
            return;
        }

        // This route does not need a key, so it only shows what is also on the
        // download page. The row also has the IP address and the browser of the
        // uploader, and the links to edit and delete the file.
        $data = json_decode($file->file_data, true);

        // Programs can still use the old names of two fields
        echo json_encode(array_intersect_key(
            $this->getFields($data) + $data,
            array_flip([
                'file_id', 'filename', 'filehash', 'filesize', 'filetype', 'filemime',
                'uploaddate', 'fileurl', 'directlink', 'downloadlink', 'qrcode',
            ])
        ) + ['shortlink' => $this->shortLinks->getLink($file)]);
    }

    private function handlePostRequest(): void
    {
        $lang = $this->localization->loadLangauge("en");

        if (FileTypes::isRequestTooLarge()) {
            $this->respondBadRequest($lang["general"]['file_is_too_large']);
            return;
        }

        if (!isset($_FILES['file']) || $_FILES['file']['error'] === UPLOAD_ERR_NO_FILE) {
            $this->respondBadRequest($lang["general"]['file_is_empty']);
            return;
        }

        $_FILES['file']['name'] = FileTypes::cleanFilename($_FILES['file']['name']);

        $this->gateway->setSiteUrl(SITE_URL);
        $this->gateway->setQrCodeService(Uploader::QR_CODE_SERVICE);
        $this->gateway->generateUserID();
        $this->gateway->createUserCloud("../" . UPLOAD_FOLDER);
        $this->gateway->setUploadFolder([
            "folder_name" => UPLOAD_FOLDER . '/' . $this->gateway->getUserID(),
            "folder_path" => realpath($this->gateway->getUserCloud("../" . UPLOAD_FOLDER)),
        ]);
        $this->gateway->enableProtection();
        FileTypes::allowAll($this->gateway);
        // The library does not know limits like 1.5 MB
        $this->gateway->setSizeLimit(Storage::toBytes($this->role->get($_SESSION['user_role'])->size_limit) . ' B');
        $this->gateway->generateFileID();
        $this->gateway->setUpload(new \Farisc0de\PhpFileUploading\File($_FILES['file'], $this->utils));

        if (!$this->gateway->checkIfNotEmpty()) {
            $this->respondBadRequest($lang["general"]['file_is_empty']);
            exit();
        }

        if (!$this->gateway->checkSize()) {
            $this->respondBadRequest($lang["general"]['file_is_too_large']);
            exit();
        }

        if (!$this->gateway->checkForbidden()) {
            $this->respondBadRequest($lang["general"]['file_name_is_forbidden']);
            exit();
        }

        if (!$this->gateway->checkExtension()) {
            $this->respondBadRequest($lang["general"]['file_type_is_not_allowed']);
            exit();
        }

        if (!in_array(mime_content_type($_FILES['file']['tmp_name']), FileTypes::mimeTypes($_FILES['file']['name']), true)) {
            $this->respondBadRequest($lang["general"]['file_mime_type_is_not_allowed']);
            exit();
        }

        if ($this->blockedFiles->isBlocked($_FILES['file']['tmp_name'])) {
            $this->respondBadRequest($lang["general"]['file_blocked']);
            return;
        }

        $owner = $_SESSION['user_id'];
        $size = (int) $_FILES['file']['size'];

        if (!$this->storage->hasSpace($owner, $size)) {
            $this->respondBadRequest($this->storage->getError($owner, $lang));
            return;
        }

        try {
            $scan = $this->virusScanner->scan($_FILES['file']['tmp_name']);
        } catch (\RuntimeException $e) {
            http_response_code(503);
            echo json_encode(["error" => $e->getMessage()]);
            return;
        }

        if ($scan->isInfected()) {
            $this->respondBadRequest("Virus detected: {$scan->getVirusName()}");
            return;
        }

        // The library uses the time for its names. Two copies of a file that arrive in
        // the same moment would share one file on the disk, also when one is deleted
        $name = $_FILES['file']['name'];
        $_FILES['file']['name'] = bin2hex(random_bytes(32)) . '.' . pathinfo($_FILES['file']['name'], PATHINFO_EXTENSION);
        $this->gateway->setUpload(new \Farisc0de\PhpFileUploading\File($_FILES['file'], $this->utils));

        if ($this->gateway->upload()) {
            $data = $this->getFileData($name);
            $is_saved = $this->storage->save($owner, $this->gateway->getFileID(), $size, fn() => $this->handler->addFile(
                $this->gateway->getFileID(),
                $this->gateway->getUserID(),
                json_encode($data),
                json_encode([
                    "ip_address" => $this->dataCollection->collectIP(),
                    "country" => $this->dataCollection->idendifyCountry(),
                    "browser" => $this->dataCollection->getBrowser($this->browser),
                    "os" => $this->dataCollection->getOS()
                ]),
                json_encode([
                    "delete_at" => [
                        "downloads" => 0,
                        "days" => $this->role->getMaxDays($_SESSION['user_role']),
                    ],
                ])
            ));

            // Another file was faster and used the rest of the space
            if (!$is_saved) {
                (new Utils())->deleteUploadedFile($owner, (object) $data);
                $this->respondBadRequest($this->storage->getError($owner, $lang));
                return;
            }
        }

        $this->respondCreated($this->getFields($this->getFileData($name)) + [
            'shortlink' => $this->shortLinks->getLink((object) ['file_id' => $this->gateway->getFileID()])
        ]);
    }

    /**
     * Get the data of the new file like the upload page stores it
     *
     * @param string $name
     *  The original name. The library only knows the name on the disk
     * @return array
     */
    private function getFileData($name): array
    {
        $data = json_decode($this->gateway->getJSON(), true);

        return [
            'filename' => $name,
            'filehash' => $data['filename'],
            'hash' => $data['filehash'],
            'filetype' => $data['filemime'],
        ] + $data;
    }

    /**
     * Get the fields of a file for an answer
     *
     * @param array $data
     *  The data of the file
     * @return array
     *  filehash is always the SHA-256 hash. The database has the name on the disk in this
     *  field for most files
     */
    private function getFields(array $data): array
    {
        $data['filehash'] = $data['hash'] ?? $data['filehash'] ?? '';
        $data['filemime'] = $data['filetype'] ?? $data['filemime'] ?? '';

        return array_diff_key($data, array_flip(['hash', 'filetype', 'fileurl', 'sitename']));
    }

    /**
     * Respond with 422 Unprocessable Entity
     *
     * @param array $errors
     * @return void
     */
    public function respondUnprocessableEntity(array $errors): void
    {
        http_response_code(422);
        echo json_encode(["errors" => $errors]);
    }

    /**
     * Respond with 405 Method Not Allowed
     *
     * @param array $allowed_method
     * @return void
     */
    public function respondMethodNotAllowed(array $allowed_method): void
    {
        http_response_code(405);
        header("Allow: " . implode(", ", $allowed_method));
    }

    /**
     * Respond with 404 Not Found
     *
     * @param string $id
     * @return void
     */
    public function respondNotFound(string $id): void
    {
        http_response_code(404);
        echo json_encode([
            "id" => $id,
            "message" => "File not found"
        ]);
    }

    /**
     * Respond with 201 Created
     *
     * @param mixed $file
     * @return void
     */
    public function respondCreated(mixed $file): void
    {
        http_response_code(201);
        echo json_encode($file);
    }

    /**
     * Respond with 403 Forbidden
     *
     * @param mixed $message
     * @return void
     */
    public function respondForbidden($message): void
    {
        http_response_code(403);
        echo json_encode(["error" => $message]);
    }

    /**
     * Respond with 400 Bad Request
     *
     * @param mixed $message
     * @return void
     */
    public function respondBadRequest($message): void
    {
        http_response_code(400);
        echo json_encode(["error" => $message]);
    }

    /**
     * Get validation errors
     *
     * @param array $data
     * @param boolean $is_new
     * @return array
     */
    public function getValidationErrors(array $data, bool $is_new = true): array
    {
        $errors = [];

        if ($is_new && empty($data['file'])) {
            $errors[] = "File is required";
        }

        return $errors;
    }
}
