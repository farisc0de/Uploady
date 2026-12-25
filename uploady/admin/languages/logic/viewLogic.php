<?php

$search = is_string($_GET['search'] ?? null) ? trim($_GET['search']) : '';

$languages = array_filter(
    $localization->getLanguages(),
    fn($row) => $search === ''
        || mb_stripos($row->language, $search) !== false
        || strcasecmp($row->language_code, $search) === 0
);

// The languages of the website are first
usort($languages, fn($a, $b) => [$b->is_active, $a->language] <=> [$a->is_active, $b->language]);
