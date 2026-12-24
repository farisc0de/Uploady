<?php

$loclizer = new Uploady\Localization($db);

$language = $loclizer->loadLangauge($_GET["lang"] ?? '');

if (!$language || !$loclizer->getLanguageByCode($_GET["lang"])) {
    $utils->redirect($utils->siteUrl('/admin/languages/view.php?msg=error'));
}
