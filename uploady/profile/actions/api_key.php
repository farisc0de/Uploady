<?php
include_once '../../session.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $utils->redirect($utils->siteUrl('/profile/account.php'));
}

if (!$auth->checkToken($_POST['csrf'] ?? '', $_SESSION['csrf'] ?? '')) {
    $utils->redirect($utils->siteUrl('/profile/account.php?msg=csrf'));
}

$user->replaceApiKey((int) $data->id);
(new Uploady\ActivityLog($db))->add('account_api_key_replaced', $data);

$utils->redirect($utils->siteUrl('/profile/account.php?msg=api_key_replaced'));
