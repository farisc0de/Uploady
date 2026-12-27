<?php

include_once '../../session.php';

$custom_code = new Uploady\CustomCode($db);
$version = $custom_code->getVersion($_POST['version'] ?? null);
$is_restored = $version && $custom_code->publish($version->type, $version->code, $data->username);

if ($is_restored) {
    (new Uploady\ActivityLog($db))->add('custom_code_restored', $data, Uploady\CustomFiles::codeName($version->type));
}

$utils->redirect($utils->siteUrl('/admin/custom/view.php?msg=' . ($is_restored ? 'code_published' : 'error')));
