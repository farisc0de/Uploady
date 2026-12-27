<?php
include_once '../../session.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $utils->redirect($utils->siteUrl('/profile/account.php'));
}

if (!$auth->checkToken($_POST['csrf'] ?? '', $_SESSION['csrf'] ?? '')) {
    $utils->redirect($utils->siteUrl('/profile/account.php?msg=csrf'));
}

if ($data->role == 3) {
    $utils->redirect($utils->siteUrl('/profile/account.php?msg=error'));
}

$error = $auth->confirmPassword($data, $_POST['delete_password'] ?? '');

if ($error) {
    $utils->redirect($utils->siteUrl("/profile/account.php?msg={$error}"));
}

(new Uploady\Handler\UploadHandler($db))->deleteUserFiles($data, $user, $utils);
(new Uploady\Comments($db))->deleteByUser((int) $data->id);

$user->delete((int) $data->id);
(new Uploady\ActivityLog($db))->add('account_deleted', $data);

$utils->redirect($utils->siteUrl('/logout.php?redirect=delete'));
