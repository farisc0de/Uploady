<?php

include_once '../../session.php';

if ($_SERVER['REQUEST_METHOD'] == "POST") {

    if (!$auth->checkToken($_POST['csrf'], $_SESSION['csrf'])) {
        $utils->redirect(SITE_URL . "/admin/translations/view.php?msg=csrf");
    }

    $translation = new Uploady\PageTranslation($db);

    // The first option of both lists has no id
    if (!ctype_digit($_POST['lang_id'] ?? '') || !ctype_digit($_POST['page_id'] ?? '')) {
        $utils->redirect($utils->siteUrl('/admin/translations/view.php?msg=error'));
    }

    if ($translation->getTranslation($_POST['lang_id'], $_POST['page_id'])) {
        $utils->redirect($utils->siteUrl('/admin/translations/view.php?msg=already_exists'));
    }

    $translation->addTranslation($_POST);
    (new Uploady\ActivityLog($db))->add('translation_added', $data, $_POST['title'], [['language', array_column($localization->getLanguages(), 'language_code', 'id')[$_POST['lang_id']] ?? '']]);
    $utils->redirect(SITE_URL . '/admin/translations/view.php?msg=translation_added');
}
