<?php

include_once '../session.php';

header("Content-type: application/json; charset=UTF-8");
header("Expires: Mon, 26 Jul 1997 05:00:00 GMT");
header("Last-Modified: " . gmdate("D, d M Y H:i:s") . " GMT");
header("Cache-Control: no-store, no-cache, must-revalidate");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

use Uploady\Handler\UploadHandler;
use Farisc0de\PhpFileUploading\File;
use Farisc0de\PhpFileUploading\Utility;
use Farisc0de\PhpFileUploading\UploadManager;
use Farisc0de\PhpFileUploading\Storage\LocalStorage;
use Farisc0de\PhpFileUploading\Validation\ValidationChain;
use Farisc0de\PhpFileUploading\Validation\Validators\ExtensionValidator;
use Farisc0de\PhpFileUploading\Validation\Validators\MimeTypeValidator;
use Farisc0de\PhpFileUploading\Validation\Validators\SizeValidator;
use Farisc0de\PhpFileUploading\Validation\Validators\FilenameValidator;


$utility = new Utility();
$dataCollection = new Uploady\DataCollection();
$browser = new Wolfcast\BrowserDetection();
$role = new Uploady\Role($db, $user);
$handler = new UploadHandler($db);

if ($_SERVER['REQUEST_METHOD'] === "POST") {
    try {
        if (Uploady\FileTypes::isRequestTooLarge()) {
            throw new \RuntimeException($lang["general"]['file_is_too_large']);
        }

        if (!isset($_FILES['file']) || $_FILES['file']['error'] === UPLOAD_ERR_NO_FILE) {
            throw new \RuntimeException($lang["general"]['file_is_empty']);
        }

        $_FILES['file']['name'] = Uploady\FileTypes::cleanFilename($_FILES['file']['name']);

        if ((new Uploady\BlockedFiles($db, $utils))->isBlocked($_FILES['file']['tmp_name'])) {
            throw new \RuntimeException($lang["general"]['file_blocked']);
        }

        $userId = UploadManager::createUserId();
        $storage = new Uploady\Storage($db, $utils);

        if (!$storage->hasSpace($userId, (int) $_FILES['file']['size'])) {
            throw new \RuntimeException($storage->getError($userId, $lang));
        }

        $fileId = UploadManager::createFileId();

        $userRole = $role->get($_SESSION['user_role']);
        $sizeLimit = $userRole->size_limit ?? '1 GB';

        $userUploadDir = realpath("../" . UPLOAD_FOLDER) . '/' . $userId;
        if (!is_dir($userUploadDir)) {
            mkdir($userUploadDir, 0755, true);
        }

        $folder = new LocalStorage(
            $userUploadDir,
            0755,
            0644,
            SITE_URL . '/' . UPLOAD_FOLDER . '/' . $userId
        );

        $validator = new ValidationChain();
        $validator
            ->addValidator(new FilenameValidator([
                'b374k.php', 'c99.php', 'r57.php', 'wso.php', 'webadmin.php', 'weevely.php',
                'shell.php', 'backdoor.php', 'cmd.php', 'system.php', 'exec.php', 'alfa.php',
                'mini.php', 'bypass.php', 'rootkit.php', 'filesman.php', 'adminer.php', 'phpinfo.php',
                '.htaccess', '.htpasswd', 'config.php', 'wp-config.php', 'configuration.php'
            ]))
            ->addValidator(new ExtensionValidator(Uploady\FileTypes::extensions()))
            ->addValidator(new MimeTypeValidator(Uploady\FileTypes::mimeTypes($_FILES['file']['name'])))
            ->addValidator(new SizeValidator(null, $sizeLimit));

        $uploadManager = new UploadManager(
            $folder,
            $validator,
            null,
            Uploady\VirusScanner::fromSettings($st),
            null
        );

        $uploadManager->setHashFilenames(HASH_FILENAMES);

        $uploadManager->setSiteUrl(SITE_URL);
        $uploadManager->setUserId($userId);
        $uploadManager->setFileId($fileId);

        $uploadManager->setBaseFolderName(UPLOAD_FOLDER . '/' . $userId);

        // Without hashed names, a second file with the same name would replace the first
        $extension = strtolower(pathinfo($_FILES['file']['name'], PATHINFO_EXTENSION));

        if (!HASH_FILENAMES && in_array($extension, Uploady\FileTypes::extensions(), true)) {
            $_FILES['file']['name'] = $utils->getUnusedFilename($userUploadDir, $_FILES['file']['name']);
            $reservedPath = "{$userUploadDir}/{$_FILES['file']['name']}";
        }

        $file = new File($_FILES['file'], $utility);
        $clientIp = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

        $result = $uploadManager->upload($file, '', $clientIp);

        foreach ($result->getRateLimitHeaders() as $header => $value) {
            header("{$header}: {$value}");
        }

        if ($result->isSuccess()) {
            // The name can contain characters like # or % when it is not hashed
            $directLink = $utils->siteUrl('/' . UPLOAD_FOLDER . '/' . $userId . '/' . rawurlencode($result->getStoredFilename()));

            $fileData = [
                'filename' => $result->getOriginalFilename(),
                'filehash' => $result->getStoredFilename(),
                'filesize' => $utility->formatBytes($result->getFileSize()),
                'uploaddate' => date('Y-m-d H:i:s'),
                'fileurl' => $directLink,
                'filetype' => $result->getMimeType(),
                'file_id' => $fileId,
                'user_id' => $userId,
                'sitename' => SITE_URL,
                'hash' => $result->getFileHash(),
                'qrcode' => $result->getQrCode(),
                'downloadlink' => $result->getDownloadLink(),
                'directlink' => $directLink,
                'deletelink' => $result->getDeleteLink(),
                'editlink' => $result->getEditLink(),
            ];

            $userData = [
                'ip_address' => $dataCollection->collectIP(),
                'country' => $dataCollection->idendifyCountry(),
                'browser' => $dataCollection->getBrowser($browser),
                'os' => $dataCollection->getOS()
            ];

            $fileSettings = [
                'delete_at' => [
                    'downloads' => 0,
                    'days' => 0,
                ],
            ];

            $isSaved = $storage->save($userId, $fileId, (int) $result->getFileSize(), fn() => $handler->addFile(
                $fileId,
                $userId,
                json_encode($fileData),
                json_encode($userData),
                json_encode($fileSettings)
            ));

            // Another file was faster and used the rest of the space
            if (!$isSaved) {
                $utils->deleteUploadedFile($userId, json_decode(json_encode($fileData)));
                throw new \RuntimeException($storage->getError($userId, $lang));
            }

            $reservedPath = null;
            http_response_code(200);
            echo json_encode($fileData + [
                'shortlink' => (new Uploady\ShortLinks($db, $utils))->getLink((object) ['file_id' => $fileId]),
            ] + (isset($_SESSION['loggedin']) ? ['storage' => $storage->getSummary($userId, $lang)] : []));
        } else {
            http_response_code(400);
            echo json_encode([
                'error' => $result->getError(),
            ]);
        }

    } catch (\Farisc0de\PhpFileUploading\Exception\ValidationException $e) {
        http_response_code($e->getCode() === 1010 ? 429 : 400);
        echo json_encode([
            'error' => $e->getMessage(),
        ]);
    } catch (\RuntimeException $e) {
        http_response_code(400);
        echo json_encode([
            'error' => $e->getMessage(),
        ]);
    } catch (\Exception $e) {
        error_log("Uploady could not save a file: " . $e->getMessage());
        http_response_code(500);
        echo json_encode([
            'error' => $lang["general"]['upload_failed'],
        ]);
    } finally {
        // Release the name of an upload that failed
        if (isset($reservedPath) && is_file($reservedPath)) {
            unlink($reservedPath);
        }
    }
}
