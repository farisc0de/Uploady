<?php

include_once '../../session.php';

$handler = new Uploady\Handler\UploadHandler($db);

foreach ($_POST['userid'] ?? [] as $id) {
    if ($data->id == $id) {
        $utils->redirect($utils->siteUrl('/admin/users/view.php?msg=forbidden'));
    }

    $account = $user->get((int) $id);

    if ($account) {
        $handler->deleteUserFiles($account, $user, $utils);
        (new Uploady\Comments($db))->deleteByUser((int) $id);
        (new Uploady\UploadRequests($db, $utils))->deleteByUser((int) $id);
        (new Uploady\BackupCodes($db))->delete((int) $id);
        $user->delete((int) $id);
        (new Uploady\ActivityLog($db))->add('user_deleted', $data, $account->username);
    }
}

$utils->redirect($utils->siteUrl('/admin/users/view.php?msg=user_deleted'));
