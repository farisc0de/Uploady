<?php

$translation = (new Uploady\PageTranslation($db))->getTranslationRecord($_GET['id'] ?? 0);

if (!$translation) {
    $utils->redirect($utils->siteUrl('/admin/translations/view.php?msg=error'));
}

$language_names = array_column($localization->getLanguages(), 'language', 'id');
