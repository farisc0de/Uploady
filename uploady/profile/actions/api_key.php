<?php

include_once '../../session.php';

$error = $auth->confirmPassword($data, $_POST['api_password'] ?? '');

if ($error) {
    $utils->redirect($utils->siteUrl("/profile/account.php?msg={$error}"));
}

if (isset($_POST['replace'])) {
    $user->replaceApiKey((int) $data->id);
    (new Uploady\ActivityLog($db))->add('account_api_key_replaced', $data);
}

// The account page shows it once
$_SESSION['show_api_key'] = true;

$utils->redirect($utils->siteUrl('/profile/account.php' . (isset($_POST['replace']) ? '?msg=api_key_replaced' : '') . '#api'));
