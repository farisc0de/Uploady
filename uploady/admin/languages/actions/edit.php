<?php

include_once '../../session.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!$auth->checkToken($_POST['csrf'] ?? '', $_SESSION['csrf'])) {
        $utils->redirect($utils->siteUrl('/admin/languages/view.php?msg=csrf'));
    }

    $code = is_string($_POST['lang'] ?? null) ? $_POST['lang'] : '';

    if (!$localization->getLanguageByCode($code)) {
        $utils->redirect($utils->siteUrl('/admin/languages/view.php?msg=error'));
    }

    $saved = true;
    $selected_group = '';

    if (isset($_POST['update_direction']) && in_array($_POST['direction'] ?? '', ['ltr', 'rtl'], true)) {
        $localization->updateLanguageDirection($code, $_POST['direction']);
    }

    foreach (array_keys($localization->loadLangauge('en')) as $group) {
        if (!isset($_POST["update_{$group}"])) {
            continue;
        }

        $texts = [];

        foreach ($_POST as $key => $value) {
            if (str_starts_with($key, "{$group}_") && is_string($value)) {
                $texts[substr($key, strlen($group) + 1)] = $value;
            }
        }

        $selected_group = "&group={$group}";
        $saved = $localization->updateLanguage($group, $texts, $code);
    }

    if ($saved) {
        (new Uploady\ActivityLog($db))->add('language_updated', $data, $code);
    }

    $utils->redirect($utils->siteUrl(
        '/admin/languages/edit.php?lang=' . urlencode($code) . $selected_group . '&msg=' . ($saved ? 'language_updated' : 'error')
    ));
}
