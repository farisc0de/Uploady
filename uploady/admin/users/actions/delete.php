<?php
include_once '../../session.php';

if ($_SERVER['REQUEST_METHOD'] == "POST") {
    if (!$auth->checkToken($_POST['csrf'], $_SESSION['csrf'])) {
        $utils->redirect($utils->siteUrl('/admin/users/view.php?msg=csrf'));
    }

    $handler = new Uploady\Handler\UploadHandler($db);

    foreach ($_POST['userid'] ?? [] as $id) {
        if ($data->id == $id) {
            $utils->redirect($utils->siteUrl('/admin/users/view.php?msg=forbidden'));
        }

        $account = $user->get((int) $id);

        if ($account) {
            $handler->deleteUserFiles($account, $user, $utils);
            (new Uploady\Comments($db))->deleteByUser((int) $id);
            $user->delete((int) $id);
            (new Uploady\ActivityLog($db))->add('user_deleted', $data, $account->username);
        }
    }

    $utils->redirect($utils->siteUrl('/admin/users/view.php?msg=user_deleted'));
}
