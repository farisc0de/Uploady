<?php

include_once '../session.php';

header("Content-type: application/json; charset=UTF-8");
header("Cache-Control: no-store");

// Checking a file can take some time, and other pages of the visitor must not wait for it
session_write_close();

$uploader = new Uploady\Uploader($db, $utils, $role, $st, $lang);

try {
    if (Uploady\FileTypes::isRequestTooLarge()) {
        throw new \RuntimeException($lang["general"]['file_is_too_large']);
    }

    if (!isset($_FILES['file']) || $_FILES['file']['error'] === UPLOAD_ERR_NO_FILE) {
        throw new \RuntimeException($lang["general"]['file_is_empty']);
    }

    if ($_FILES['file']['error'] === UPLOAD_ERR_INI_SIZE) {
        throw new \RuntimeException($lang["general"]['file_is_too_large']);
    }

    if ($_FILES['file']['error'] !== UPLOAD_ERR_OK) {
        throw new \RuntimeException($lang["general"]['upload_failed']);
    }

    $file_id = $uploader->save($_FILES['file'], $_SESSION['user_id'], (int) $_SESSION['user_role']);

    echo json_encode($uploader->getResponse($file_id, isset($_SESSION['loggedin'])));
} catch (\Exception $e) {
    // Other errors can have details about the server
    $is_message = $e instanceof \RuntimeException && !$e instanceof \PDOException;

    $is_message || error_log("Uploady could not save a file: " . $e->getMessage());
    http_response_code($is_message ? 400 : 500);
    echo json_encode(['error' => $is_message ? $e->getMessage() : $lang["general"]['upload_failed']]);
}
