<?php

$page_translations = (new Uploady\PageTranslation($db))->getTranslations();
$slugs = array_column((new Uploady\Page($db, $localization))->getAll(), 'slug', 'id');
$language_names = array_column($localization->getLanguages(), 'language', 'id');
