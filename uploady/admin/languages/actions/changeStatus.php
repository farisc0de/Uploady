<?php

include_once '../../session.php';

$loclizer = new Uploady\Localization($db);

$lang = $_GET['lang'] ?? '';

if (!$auth->checkToken($_GET['csrf'] ?? '', $_SESSION['csrf'])) {
    $utils->redirect($utils->siteUrl("/admin/languages/view.php?msg=csrf"));
}

// English is used when another language is missing or incomplete
if (!$loclizer->getLanguageByCode($lang) || ($lang == 'en' && $_GET['status'] != "active")) {
    $utils->redirect($utils->siteUrl("/admin/languages/view.php?msg=error"));
}

if ($_GET['status'] == "active") {
    $msg = $loclizer->activateLanguage($lang) ? "language_enabled" : "error";

    if ($msg === "language_enabled") {
        (new Uploady\ActivityLog($db))->add('language_enabled', $data, $lang);
    }

    $utils->redirect($utils->siteUrl("/admin/languages/view.php?msg={$msg}"));
} else {
    $loclizer->deactivateLanguage($lang);
    (new Uploady\ActivityLog($db))->add('language_disabled', $data, $lang);
    $utils->redirect($utils->siteUrl("/admin/languages/view.php?msg=language_disabled"));
}
