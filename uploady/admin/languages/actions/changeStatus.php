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
    $loclizer->activateLanguage($lang);
    $utils->redirect($utils->siteUrl("/admin/languages/view.php?msg=language_enabled"));
} else {
    $loclizer->deactivateLanguage($lang);
    $utils->redirect($utils->siteUrl("/admin/languages/view.php?msg=language_disabled"));
}
