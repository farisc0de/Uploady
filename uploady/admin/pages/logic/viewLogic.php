<?php

$page = new Uploady\Page($db, $localization);
$page_translation = new Uploady\PageTranslation($db);

$pages = $page->getAll();
$active_languages = $localization->getActiveLanguages();

// The ids of the translations by page and language
$translated = [];

foreach ($page_translation->getTranslations() as $translation) {
    $translated[$translation->page_id][$translation->language_id] = $translation->id;
}
