<?php

$log = new Uploady\ActivityLog($db);
$log->deleteOld();

$text = fn($key) => is_string($_GET[$key] ?? null) ? trim($_GET[$key]) : '';

$per_page = 50;
$filters = [
    'search' => $text('search'),
    'group' => isset(Uploady\ActivityLog::ACTIONS[$text('group')]) ? $text('group') : '',
    'user' => (int) $text('user'),
];
$selected_user = $filters['user'] ? $user->get($filters['user']) : null;
$filters['username'] = $selected_user->username ?? '';

$total = $log->countFiltered($filters);
$page_number = min(max(1, (int) $text('page')), max(1, (int) ceil($total / $per_page)));
$entries = $log->getFiltered($filters, $per_page, ($page_number - 1) * $per_page);
$has_filters = $filters['search'] !== '' || $filters['group'] !== '' || $filters['user'];

$group_icons = [
    'logins' => 'box-arrow-in-right',
    'accounts' => 'person',
    'users' => 'people',
    'files' => 'folder2',
    'settings' => 'gear',
    'content' => 'file-earmark-text',
];

$action_icons = [];

foreach (Uploady\ActivityLog::ACTIONS as $group => $actions) {
    $action_icons += array_fill_keys($actions, $group_icons[$group]);
}

// The names of the fields that are not the same as their text
$field_texts = [
    'password' => $lang['general']['password'],
    'description' => $lang['admin']['website_description'],
    'website_logo' => $lang['admin']['logo'],
    'website_favicon' => $lang['admin']['favicon'],
    'adsense_client_code' => $lang['admin']['adsense_code'],
    'slug' => $lang['admin']['page_address'],
    'title' => $lang['admin']['role_name'],
    'recaptcha_status' => 'Google reCAPTCHA',
    'turnstile_site_key' => "Turnstile: {$lang['admin']['recaptcha_site_key']}",
    'turnstile_secret_key' => "Turnstile: {$lang['admin']['recaptcha_secret_key']}",
    'recaptcha_site_key' => "reCAPTCHA: {$lang['admin']['recaptcha_site_key']}",
    'recaptcha_secret_key' => "reCAPTCHA: {$lang['admin']['recaptcha_secret_key']}",
    'adsense_status' => 'Google AdSense',
    'analytics_status' => 'Google Analytics',
    'sharethis_status' => 'ShareThis',
    'twitter_link' => 'X (Twitter)',
    'instagram_link' => 'Instagram',
    'linkedin_link' => 'LinkedIn',
];

$show_changes = function ($entry) use ($utils, $lang, $field_texts, $direction) {
    $texts = [];

    foreach (json_decode($entry->changes ?? '[]', true) ?: [] as $change) {
        $field = array_shift($change);
        $is_switch = str_ends_with($field, '_status') || in_array($field, ['is_active', 'in_menu', 'public_upload', 'disable_signup', 'virus_scanner', 'maintenance_mode'], true);

        $values = array_map(fn($value) => match (true) {
            $is_switch => $lang['admin'][$value ? 'on' : 'off'],
            $value === '' => '&ndash;',
            default => '<bdi>' . $utils->html($value) . '</bdi>',
        }, $change);

        $texts[] = '<span>' . $utils->html($field_texts[$field] ?? $lang['admin'][$field] ?? $field)
            . ($values ? ': ' . implode($direction === 'rtl' ? ' &larr; ' : ' &rarr; ', $values) : '') . '</span>';
    }

    return implode('', $texts);
};
