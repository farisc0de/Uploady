<?php

$handler = new Uploady\Handler\UploadHandler($db);


if (isset($_GET['file_id']) && isset($_GET['user_id'])) {

    $fileID = $utils->sanitize($_GET['file_id']);
    $userID = $utils->sanitize($_GET['user_id']);

    if ($handler->fileExist($fileID) && $handler->userExist($userID) && $_SESSION['user_id'] == $userID) {
        $file = json_decode($handler->getFile($fileID)->file_data);

        // Opening the link only asks for a confirmation, so other websites and
        // link scanners can't delete the file
        if ($_SERVER['REQUEST_METHOD'] != "POST") {
            $confirm = true;
            $msg = $lang["general"]['delete_file_confirm'];
        } elseif (!$auth->checkToken($_POST['csrf'] ?? '', $_SESSION['csrf'] ?? '')) {
            $msg = $lang["general"]['csrf_error'];
        } elseif ($handler->deleteFile($fileID, $userID)) {
            $utils->deleteUploadedFile($userID, $file);

            if ($data) {
                (new Uploady\ActivityLog($db))->add('file_deleted', $data, $file->filename);
            }

            $msg = $lang["general"]['file_deleted_success'];
        } else {
            $msg = $lang["general"]['file_deleted_failed'] . " ):";
        }
    } else {
        $msg = $lang["general"]["file_or_user_not_found"];
    }
} else {
    $msg = $lang["general"]['file_id_missing'];
}

$title = $lang["general"]['delete_file_title'];
$page = 'delete_file';
