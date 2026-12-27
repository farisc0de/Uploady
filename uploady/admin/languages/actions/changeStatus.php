<?php

include_once '../../session.php';

$loclizer = new Uploady\Localization($db);

$code = is_string($_POST['lang'] ?? null) ? $_POST['lang'] : '';
$is_active = ($_POST['status'] ?? '') === 'active';

// English is used when another language is missing or incomplete
if (!$loclizer->getLanguageByCode($code) || ($code === 'en' && !$is_active)) {
    $utils->redirect($utils->siteUrl("/admin/languages/view.php?msg=error"));
}

if ($is_active) {
    $msg = $loclizer->activateLanguage($code) ? "language_enabled" : "error";

    if ($msg === "language_enabled") {
        (new Uploady\ActivityLog($db))->add('language_enabled', $data, $code);
    }

    $utils->redirect($utils->siteUrl("/admin/languages/view.php?msg={$msg}"));
} else {
    $loclizer->deactivateLanguage($code);
    (new Uploady\ActivityLog($db))->add('language_disabled', $data, $code);
    $utils->redirect($utils->siteUrl("/admin/languages/view.php?msg=language_disabled"));
}
