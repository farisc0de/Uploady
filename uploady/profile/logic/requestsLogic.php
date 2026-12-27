<?php

if (!Uploady\UploadRequests::isEnabled($st)) {
    $utils->redirect($utils->siteUrl('/profile/my_files.php'));
}

$requests = new Uploady\UploadRequests($db, $utils);
$list = $requests->getAll((int) $data->id);

[$message, $color] = [
    'request_saved' => [$lang['general']['request_saved'], 'success'],
    'request_deleted' => [$lang['general']['request_deleted'], 'success'],
    'request_invalid' => [$lang['general']['request_invalid'], 'danger'],
    'request_too_many' => [$lang['general']['request_too_many'], 'danger'],
    'password_length' => [$lang['general']['password_length'], 'danger'],
    'csrf' => [$lang['general']['csrf_error'], 'danger'],
][is_string($_GET['msg'] ?? null) ? $_GET['msg'] : ''] ?? [null, null];

$page = 'myFiles';
$title = $lang['general']['requests'];
