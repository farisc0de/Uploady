<?php

include_once '../session.php';

header("Content-type: application/json; charset=UTF-8");

$handler = new Uploady\Handler\UploadHandler($db);

if (!$auth->checkToken($_POST['csrf'] ?? '', $_SESSION['csrf'] ?? '')) {
    http_response_code(403);
    echo json_encode([
        "status" => "error",
        "message" => $lang["general"]["csrf_error"]
    ]);
} elseif (isset($_POST['file_id'])) {

    $fileID = $utils->sanitize($_POST['file_id']);
    $userID = $_SESSION['user_id'];

    if ($handler->fileExist($fileID)) {
        $fileRow = $handler->getFile($fileID);

        if (!isset($fileRow->user_id) || $fileRow->user_id !== $userID) {
            http_response_code(403);
            echo json_encode([
                "status" => "error",
                "message" => $lang["general"]["file_or_user_not_found"]
            ]);
            return;
        }

        $file = json_decode($fileRow->file_data);

        if ($handler->deleteFile($fileID, $userID)) {
            $utils->deleteUploadedFile($userID, $file);

            if ($data) {
                (new Uploady\ActivityLog($db))->add('file_deleted', $data, $file->filename);
            }

            http_response_code(200);
            echo json_encode([
                "status" => "success",
                "message" => $lang["general"]['file_deleted_success']
            ] + ($data ? ['storage' => (new Uploady\Storage($db, $utils))->getSummary($userID, $lang)] : []));
        } else {
            http_response_code(400);
            echo json_encode([
                "status" => "error",
                "message" => $lang["general"]['file_deleted_failed'] . " ):"
            ]);
        }
    } else {
        http_response_code(400);
        echo  json_encode([
            "status" => "error",
            "message" => $lang["general"]["file_or_user_not_found"]
        ]);
    }
} else {
    http_response_code(400);
    echo json_encode([
        "status" => "error",
        "message" => $lang["general"]['file_id_missing']
    ]);
}
