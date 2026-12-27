<?php

// The language and the theme that the visitor selected
$language = $_GET[$language_parameter ?? 'lang'] ?? $localization->getLanguage();
$language_row = is_string($language) ? $localization->getLanguageByCode($language) : false;

// The file of a language can be missing, for example after an update
if (
    !$language_row ||
    !$language_row->is_active ||
    !$localization->loadLangauge($language_row->language_code)
) {
    $language_row = $localization->getLanguageByCode('en');
}

$language = $language_row->language_code ?? 'en';
$direction = $language_row->language_direction ?? 'ltr';
$theme = $_GET['theme'] ?? $_SESSION['theme'] ?? 'light';

$dir = "dir=\"{$direction}\" lang=\"{$language}\"";

if ($theme == 'dark') {
    $_SESSION['theme'] = 'dark';
    $theme = 'dark';
} else {
    $_SESSION['theme'] = 'light';
    $theme = 'light';
}

// Shows the website without custom code, for example if a mistake in it hides the login form
if (isset($_GET['safe'])) {
    $_SESSION['safe_mode'] = $_GET['safe'] === '1';
}

$is_safe_mode = !empty($_SESSION['safe_mode']);

// Admins can see custom code before they publish it
if (($_GET['preview'] ?? null) === '0') {
    unset($_SESSION['code_preview']);
}

$is_code_preview = !$is_safe_mode && !empty($_SESSION['code_preview']) && ($data->role ?? null) == 3;

$localization->setLanguage($language);
$lang = $localization->loadLangauge($localization->getLanguage());
