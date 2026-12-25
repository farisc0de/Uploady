<?php
include_once '../../session.php';

$handler = new Uploady\Handler\UploadHandler($db);

if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    if (!$auth->checkToken($_POST['csrf'], $_SESSION['csrf'])) {
        $utils->redirect($utils->siteUrl('/admin/files/view.php?msg=csrf'));
    }

    foreach ($_POST['fileid'] ?? [] as $id) {
        $fileRow = $handler->getFile($id);

        if (!$fileRow) {
            continue;
        }

        $file = json_decode($fileRow->file_data);
        $handler->deleteFileAsAdmin($id);
        $utils->deleteUploadedFile($fileRow->user_id, $file);
        (new Uploady\Reports($db))->close($id, 'deleted', $data->username);
        (new Uploady\ActivityLog($db))->addForFile('file_deleted', $data, $fileRow);
    }

    $utils->redirect($utils->siteUrl('/admin/files/view.php?msg=file_deleted'));
}
