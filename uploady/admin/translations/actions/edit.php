<?php

include_once '../../session.php';

$translation = new Uploady\PageTranslation($db);
$translation->updateTranslation($_POST);
(new Uploady\ActivityLog($db))->add('translation_updated', $data, $_POST['title'], [['language', array_column($localization->getLanguages(), 'language_code', 'id')[$_POST['lang_id']] ?? '']]);
$utils->redirect(SITE_URL . '/admin/translations/view.php?msg=translation_updated');
