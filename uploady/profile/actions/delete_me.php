<?php
include_once '../../session.php';

if ($auth->checkToken($_GET['token'], $_SESSION['csrf'])) {
    if ($data->role == 3) {
        $utils->redirect($utils->siteUrl('/profile/account.php?msg=error'));
        return;
    }

    (new Uploady\Handler\UploadHandler($db))->deleteUserFiles($data, $user, $utils);

    (new Uploady\Comments($db))->deleteByUser((int) $data->id);
    $user->delete((int) $data->id);
    (new Uploady\ActivityLog($db))->add('account_deleted', $data);
    $utils->redirect($utils->siteUrl('/logout.php?redirect=delete'));
} else {
    $utils->redirect($utils->siteUrl('/profile/account.php?msg=csrf'));
}
