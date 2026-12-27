<?php

include_once '../../session.php';

$custom_code = new Uploady\CustomCode($db);
$codes = is_array($_POST['code'] ?? null) ? $_POST['code'] : [];

foreach ($codes as $type => $code) {
    if (!Uploady\CustomCode::isValid($type, $code)) {
        $utils->redirect($utils->siteUrl('/admin/custom/view.php?msg=code_too_long'));
    }
}

foreach ($codes as $type => $code) {
    $custom_code->saveDraft($type, $code, $data->username);
}

// Only this session gets the drafts
$_SESSION['code_preview'] = true;
unset($_SESSION['safe_mode']);

$utils->redirect($utils->siteUrl('/index.php'));
