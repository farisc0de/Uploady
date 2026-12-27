<?php

namespace Uploady;

use Farisc0de\PhpFileUploading\Exception\StorageException;
use Farisc0de\PhpFileUploading\Exception\ValidationException;
use Farisc0de\PhpFileUploading\File;
use Farisc0de\PhpFileUploading\UploadManager;
use Farisc0de\PhpFileUploading\UploadResult;
use Farisc0de\PhpFileUploading\Utility;
use Farisc0de\PhpFileUploading\Validation\ValidationChain;
use Farisc0de\PhpFileUploading\Validation\Validators\ExtensionValidator;
use Farisc0de\PhpFileUploading\Validation\Validators\FilenameValidator;
use Farisc0de\PhpFileUploading\Validation\Validators\MimeTypeValidator;
use Farisc0de\PhpFileUploading\Validation\Validators\SizeValidator;

/**
 * Check a complete file and add it to the files of a user
 *
 * @package Uploady
 * @version 3.0.x
 * @author fariscode <farisksa79@gmail.com>
 * @license MIT
 * @link https://github.com/farisc0de/Uploady
 */
class Uploader
{
    /**
     * The API returns an address with a QR code. Nothing is sent to this service before
     * somebody opens it, and the pages of Uploady have their own QR codes
     */
    public const QR_CODE_SERVICE = 'https://quickchart.io/qr';

    private const FORBIDDEN_NAMES = [
        'b374k.php', 'c99.php', 'r57.php', 'wso.php', 'webadmin.php', 'weevely.php',
        'shell.php', 'backdoor.php', 'cmd.php', 'system.php', 'exec.php', 'alfa.php',
        'mini.php', 'bypass.php', 'rootkit.php', 'filesman.php', 'adminer.php', 'phpinfo.php',
        '.htaccess', '.htpasswd', 'config.php', 'wp-config.php', 'configuration.php',
    ];

    /**
     * Uploader class constructor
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
     * @return void
     */
    public function __construct(private $db, private $utils, private $role, private array $settings, private array $lang)
    {
    }

    /**
     * Check a file and save it
     *
     * @param array $file
     *  The file like in $_FILES. The caller deletes tmp_name
     * @param string $user_id
     *  The id of the owner
     * @param int $role_id
     *  The role of the owner
     * @return string
     *  Return the id of the file
     * @throws RejectedFileException
     *  If the file will never be accepted
     * @throws \RuntimeException
     *  If it could be accepted later. The message can be shown to the user
     */
    public function save(array $file, string $user_id, int $role_id): string
    {
        $file['name'] = FileTypes::cleanFilename($file['name']);

        if ((new BlockedFiles($this->db, $this->utils))->isBlocked($file['tmp_name'])) {
            throw new RejectedFileException($this->lang['general']['file_blocked']);
        }

        $storage = new Storage($this->db, $this->utils);

        if (!$storage->hasSpace($user_id, (int) $file['size'])) {
            throw new StorageFullException($storage->getError($user_id, $this->lang));
        }

        $folder = realpath(APP_PATH . UPLOAD_FOLDER) . '/' . $user_id;

        // Another upload can create it at the same time
        is_dir($folder) || @mkdir($folder, 0755, true) || is_dir($folder) || throw new \RuntimeException($this->lang['general']['upload_failed']);

        // Without hashed names, a second file with the same name would replace the first
        $reserved_path = null;
        $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

        if (!HASH_FILENAMES && in_array($extension, FileTypes::extensions(), true)) {
            $file['name'] = $this->utils->getUnusedFilename($folder, $file['name']);
            $reserved_path = "{$folder}/{$file['name']}";
        }

        try {
            $file_id = UploadManager::createFileId();
            $result = $this->store($file, $folder, $user_id, $file_id, $role_id);

            if (!$result->isSuccess()) {
                throw self::isRejected($result) ? new RejectedFileException($result->getError()) : new \RuntimeException($this->getServerError($result));
            }

            $this->addToDatabase($storage, $result, $user_id, $file_id, $role_id);
            $reserved_path = null;

            return $file_id;
        } finally {
            // Release the name of an upload that failed
            if ($reserved_path !== null && is_file($reserved_path)) {
                unlink($reserved_path);
            }
        }
    }

    /**
     * Get the answer for the upload page
     *
     * @param string $file_id
     *  The id of the file
     * @param bool $has_account
     *  Guests do not see the used storage
     * @return array|null
     *  Return null if the file does not exist any more
     */
    public function getResponse($file_id, bool $has_account): ?array
    {
        $file = (new Handler\UploadHandler($this->db))->getFile($file_id);

        if (!$file) {
            return null;
        }

        return json_decode($file->file_data, true) + [
            'shortlink' => (new ShortLinks($this->db, $this->utils))->getLink($file),
        ] + ($has_account ? ['storage' => (new Storage($this->db, $this->utils))->getSummary($file->user_id, $this->lang)] : []);
    }

    /**
     * Check if a file will never be accepted
     *
     * @param UploadResult $result
     *  The result of an upload that failed
     * @return bool
     *  Return false if the server has a problem, so it could work later
     */
    public static function isRejected(UploadResult $result): bool
    {
        return $result->getValidationResult()?->isFailed()
            || in_array($result->getErrorCode(), [ValidationException::CODE_VIRUS_DETECTED, ValidationException::CODE_EMPTY_FILE], true);
    }

    /**
     * Get the message for a problem of the server
     *
     * @param UploadResult $result
     *  The result of an upload that failed
     * @return string
     */
    private function getServerError(UploadResult $result): string
    {
        // These messages have paths of the server
        if ($result->getErrorCode() >= StorageException::CODE_WRITE_FAILED) {
            error_log("Uploady could not save a file: {$result->getError()}");

            return $this->lang['general']['upload_failed'];
        }

        return $result->getError();
    }

    /**
     * Check the file and put it into the folder of the user
     *
     * @param array $file
     *  The file like in $_FILES
     * @param string $folder
     *  The folder of the user
     * @param string $user_id
     *  The id of the owner
     * @param string $file_id
     *  The id of the file
     * @param int $role_id
     *  The role of the owner
     * @return UploadResult
     */
    private function store(array $file, $folder, $user_id, $file_id, int $role_id): UploadResult
    {
        $validator = (new ValidationChain())
            ->addValidator(new FilenameValidator(self::FORBIDDEN_NAMES))
            ->addValidator(new ExtensionValidator(FileTypes::extensions()))
            ->addValidator(new MimeTypeValidator(FileTypes::mimeTypes($file['name'])))
            ->addValidator(new SizeValidator(null, $this->role->get($role_id)->size_limit ?? '1 GB'));

        $manager = new UploadManager(
            new LinkStorage($folder, 0755, 0644, SITE_URL . '/' . UPLOAD_FOLDER . '/' . $user_id),
            $validator,
            null,
            VirusScanner::fromSettings($this->settings),
            null
        );

        $manager->setHashFilenames(HASH_FILENAMES);
        // An empty file with this name already reserves it, see save()
        $manager->setOverwriteExisting(!HASH_FILENAMES);
        $manager->setQrCodeService(self::QR_CODE_SERVICE);
        $manager->setSiteUrl(SITE_URL);
        $manager->setUserId($user_id);
        $manager->setFileId($file_id);
        $manager->setBaseFolderName(UPLOAD_FOLDER . '/' . $user_id);

        return $manager->upload(new File($file, new Utility()), '', $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
    }

    /**
     * Add the row of a stored file
     *
     * @param \Uploady\Storage $storage
     *  An object from the Storage class
     * @param UploadResult $result
     *  The stored file
     * @param string $user_id
     *  The id of the owner
     * @param string $file_id
     *  The id of the file
     * @param int $role_id
     *  The role of the owner
     * @return void
     */
    private function addToDatabase($storage, UploadResult $result, $user_id, $file_id, int $role_id): void
    {
        // The name can contain characters like # or % when it is not hashed
        $direct_link = $this->utils->siteUrl('/' . UPLOAD_FOLDER . '/' . $user_id . '/' . rawurlencode($result->getStoredFilename()));
        $collection = DataCollection::fromSettings($this->settings);

        $file_data = [
            'filename' => $result->getOriginalFilename(),
            'filehash' => $result->getStoredFilename(),
            'filesize' => (new Utility())->formatBytes($result->getFileSize()),
            'uploaddate' => date('Y-m-d H:i:s'),
            'fileurl' => $direct_link,
            'filetype' => $result->getMimeType(),
            'file_id' => $file_id,
            'user_id' => $user_id,
            'sitename' => SITE_URL,
            'hash' => $result->getFileHash(),
            'qrcode' => $result->getQrCode(),
            'downloadlink' => $result->getDownloadLink(),
            'directlink' => $direct_link,
            'deletelink' => $result->getDeleteLink(),
            'editlink' => $result->getEditLink(),
        ];

        $user_data = [
            'ip_address' => $collection->collectIP(),
            'country' => $collection->idendifyCountry(),
            'browser' => $collection->getBrowser(new \Wolfcast\BrowserDetection()),
            'os' => $collection->getOS(),
        ];

        $file_settings = ['delete_at' => ['downloads' => 0, 'days' => $this->role->getMaxDays($role_id)]];
        $is_saved = false;

        try {
            $is_saved = $storage->save($user_id, $file_id, (int) $result->getFileSize(), fn() => (new Handler\UploadHandler($this->db))->addFile(
                $file_id,
                $user_id,
                json_encode($file_data),
                json_encode($user_data),
                json_encode($file_settings)
            ));
        } finally {
            if (!$is_saved) {
                $this->utils->deleteUploadedFile($user_id, (object) $file_data);
            }
        }

        // Another file was faster and used the rest of the space
        if (!$is_saved) {
            throw new StorageFullException($storage->getError($user_id, $this->lang));
        }
    }
}
