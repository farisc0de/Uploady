<?php

$code = is_string($_GET['lang'] ?? null) ? $_GET['lang'] : '';
$edited_language = $localization->getLanguageByCode($code);
$texts = $edited_language ? $localization->loadLangauge($code) : null;

if (!$texts) {
    $utils->redirect($utils->siteUrl('/admin/languages/view.php?msg=error'));
}

$english = $localization->loadLangauge('en');
$group = is_string($_GET['group'] ?? null) && isset($english[$_GET['group']]) ? $_GET['group'] : 'general';
