<?php
include_once '../../session.php';

if ($auth->checkToken($_GET['token'], $_SESSION['csrf'])) {
    if ($data->role == 3) {
        $utils->redirect($utils->siteUrl('/profile/account.php?msg=error'));
        return;
    }

    // Some old accounts share a user id, so the files can belong to someone else too
    if ($user->countByUserId($data->user_id) === 1) {
        $handler = new Uploady\Handler\UploadHandler($db);

        foreach ($handler->getFilesById($data->user_id) as $file) {
            $handler->deleteFile($file->file_id, $data->user_id);
            $utils->deleteUploadedFile($data->user_id, json_decode($file->file_data));
        }
    }

    $user->delete((int) $data->id);
    $utils->redirect($utils->siteUrl('/logout.php?redirect=delete'));
} else {
    $utils->redirect($utils->siteUrl('/profile/account.php?msg=csrf'));
}
