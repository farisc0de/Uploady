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

$utility = new Utility();
$role = new Uploady\Role($db, $user);
$handler = new UploadHandler($db);

if ($_SERVER['REQUEST_METHOD'] === "POST") {

    if (!$auth->checkToken($_POST['csrf'] ?? '', $_SESSION['csrf'] ?? '')) {
        http_response_code(403);
        echo json_encode([
            "error" => $lang["general"]["csrf_error"],
        ]);
        exit;
    }

    if (in_array($_GET['action'] ?? '', ['delete_settings', 'password', 'tags', 'comments'], true)) {
        $file = is_string($_POST['file_id'] ?? null) ? $handler->getFile($_POST['file_id']) : null;

        if (!$file || $file->user_id !== $_SESSION['user_id']) {
            $utils->redirect($utils->siteUrl('/index.php'));
        }

        if ($_GET['action'] === 'tags') {
            $isSaved = (new Uploady\Tags($db))->set($file, Uploady\Tags::parse($_POST['tags'] ?? ''));
            $utils->redirect($utils->siteUrl('/edit.php?file_id=' . urlencode($file->file_id) . '&msg=' . ($isSaved ? 'tags_saved' : 'tags_limit')));
        }

        $settings = json_decode($file->file_settings, true) ?: [];
        $msg = 'file_settings_saved';

        if ($_GET['action'] === 'delete_settings') {
            // The new limit is not reached yet
            unset($settings['limit_reached_at']);

            $settings['delete_at'] = [
                "days" => max(0, (int) $_POST['days']),
                "downloads" => max(0, (int) $_POST['downloads']),
            ];
        } elseif ($_GET['action'] === 'comments') {
            unset($settings['comments_off']);

            if (empty($_POST['comments'])) {
                $settings['comments_off'] = true;
            }
        } elseif (isset($_POST['remove'])) {
            unset($settings['password']);
            $msg = 'password_removed';
        } else {
            $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

            // Longer passwords would be cut off
            if (strlen($password) < 6 || strlen($password) > 72) {
                $utils->redirect($utils->siteUrl("/edit.php?file_id=" . urlencode($file->file_id) . "&msg=password_length"));
            }

            $settings['password'] = password_hash($password, PASSWORD_BCRYPT);
            $msg = 'password_saved';
        }

        $handler->updateFileSettings($file->file_id, $_SESSION['user_id'], json_encode($settings));

        $utils->redirect($utils->siteUrl("/edit.php?file_id=" . urlencode($file->file_id) . "&msg={$msg}"));
    }

    if (isset($_GET['action']) && $_GET['action'] == "edit_image") {
        try {
            if (!isset($_FILES['file']) || $_FILES['file']['error'] === UPLOAD_ERR_NO_FILE) {
                throw new \RuntimeException($lang["general"]['file_is_empty']);
            }

            $userRole = $role->get($_SESSION['user_role']);
            $sizeLimit = $userRole->size_limit ?? '1 GB';

            $userUploadDir = realpath("../" . UPLOAD_FOLDER) . '/' . $_SESSION['user_id'];
            $file = new File($_FILES['file'], $utility);
            
            $targetFilename = basename($_FILES['file']['name']);
            
            $allowedMimes = array_filter(Uploady\FileTypes::mimeTypeMap(), fn($mime) => str_starts_with($mime, 'image/') && $mime !== 'image/svg+xml');
            $allowedExtensions = array_merge(array_keys($allowedMimes), ['svg']);
            
            $extension = strtolower(pathinfo($targetFilename, PATHINFO_EXTENSION));
            if (!in_array($extension, $allowedExtensions)) {
                throw new \RuntimeException($lang["general"]['file_type_is_not_allowed'] ?? 'File type not allowed');
            }
            
            $mimeType = $file->getMime();
            if (!in_array($mimeType, $allowedMimes)) {
                throw new \RuntimeException($lang["general"]['file_mime_type_is_not_allowed'] ?? 'MIME type not allowed');
            }
            
            $maxBytes = $utility->sizeInBytes($sizeLimit);
            if ($_FILES['file']['size'] > $maxBytes) {
                throw new \RuntimeException($lang["general"]['file_is_too_large'] ?? 'File is too large');
            }
            
            $targetPath = $userUploadDir . '/' . $targetFilename;

            // This action only replaces an existing image. New files must go through
            // upload_file.php.
            if (!is_file($targetPath)) {
                throw new \RuntimeException($lang["general"]['file_or_user_not_found']);
            }

            $fileRow = (new Uploady\FileAccess($db, $handler, $utils))->findByPath($_SESSION['user_id'], $targetFilename);

            if (!$fileRow || $fileRow->is_banned || (new Uploady\BlockedFiles($db, $utils))->isBlocked($_FILES['file']['tmp_name'])) {
                throw new \RuntimeException($lang["general"]['file_blocked']);
            }

            $storage = new Uploady\Storage($db, $utils);
            $growth = $_FILES['file']['size'] - filesize($targetPath);

            if ($growth > 0 && !$storage->hasSpace($fileRow->user_id, $growth)) {
                throw new \RuntimeException($storage->getError($fileRow->user_id, $lang));
            }

            if (Uploady\VirusScanner::fromSettings($st)->scan($_FILES['file']['tmp_name'])->isInfected()) {
                throw new \RuntimeException($lang["general"]['upload_failed']);
            }

            if (move_uploaded_file($_FILES['file']['tmp_name'], $targetPath)) {
                chmod($targetPath, 0644);
                // PHP still knows the size of the old image
                clearstatcache(true, $targetPath);

                $storage->setSize($fileRow->file_id, filesize($targetPath));

                // The size and the checksum are shown on the download page
                $handler->updateFile($fileRow->file_id, $fileRow->user_id, json_encode([
                    'filesize' => $utility->formatBytes(filesize($targetPath)),
                    'hash' => hash_file('sha256', $targetPath),
                ] + json_decode($fileRow->file_data, true)));
                
                http_response_code(200);
                echo json_encode([
                    "success" => $lang["general"]['image_saved_success'],
                    "url" => $utils->siteUrl('/' . UPLOAD_FOLDER . '/' . $_SESSION['user_id'] . '/' . rawurlencode($targetFilename)),
                ]);
            } else {
                throw new \RuntimeException($lang["general"]['upload_failed']);
            }

        } catch (\RuntimeException $e) {
            http_response_code(400);
            echo json_encode([
                "error" => $e->getMessage(),
            ]);
        } catch (\Exception $e) {
            error_log("Uploady could not save an image: " . $e->getMessage());
            http_response_code(500);
            echo json_encode([
                "error" => $lang["general"]['upload_failed'],
            ]);
        }
    }
}
