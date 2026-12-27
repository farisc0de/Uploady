<?php

// The top of every page in the admin panel.
// $page_title: the heading, $page_text: a short explanation, $page_actions: HTML
// of the buttons next to the heading, $page_parent: [address, title] of the page above,
// $page_styles and $page_scripts: more files from the assets folder

$navigation = [
    [null, [
        ['admin/index.php', 'speedometer2', 'dashboard'],
    ]],
    ['nav_manage', [
        ['admin/users/view.php', 'people', 'users'],
        ['admin/roles/view.php', 'shield-check', 'roles'],
        ['admin/files/view.php', 'folder2', 'files'],
        ['admin/reports/view.php', 'flag', 'reports'],
    ]],
    ['nav_content', [
        ['admin/pages/view.php', 'file-earmark-text', 'pages'],
        ['admin/translations/view.php', 'translate', 'page_translations'],
        ['admin/languages/view.php', 'globe2', 'languages'],
    ]],
    ['nav_system', [
        ['admin/settings/view.php', 'gear', 'settings'],
        ['admin/custom/view.php', 'code-slash', 'custom_code'],
        ['admin/activity/view.php', 'clock-history', 'activity'],
    ]],
];

// The numbers next to the links
$nav_counts = ['reports' => (new Uploady\Reports($db))->countOpen()];

// The address of this page with other parameters
$page_url = fn($changes) => '?' . $utils->html(http_build_query(
    $changes + array_diff_key($_GET, ['msg' => 1, 'theme' => 1, 'ui_lang' => 1])
));

$message_code = is_string($_GET['msg'] ?? null) ? $_GET['msg'] : '';
$section = basename(dirname($current_script));
$message = $lang['admin']["msg_{$message_code}_{$section}"] ?? $lang['admin']["msg_{$message_code}"] ?? null;
$is_success = preg_match('/_(created|published|blocked|unblocked|updated|deleted|added|enabled|disabled|dismissed|reopened)$/', $message_code) === 1;
?>
<!DOCTYPE html>
<html dir="<?= $direction ?>" lang="<?= $localization->getLanguage() ?>" data-bs-theme="<?= $theme ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="strict-origin">
    <meta name="robots" content="noindex">
    <title><?= $page_title ?> - <?= $utils->html($st['website_name']) ?></title>
    <link rel="icon" href="<?= $utils->html($st['website_favicon'] ?: $utils->siteUrl('/favicon.png')) ?>">
    <?php
    $utils->style('vendor/bootstrap/bootstrap' . ($direction === 'rtl' ? '.rtl' : '') . '.min.css');
    $utils->style('vendor/bootstrap-icons/bootstrap-icons.min.css');
    $utils->style('css/app.css');
    array_map([$utils, 'style'], $page_styles ?? []);
    echo Uploady\BrandColor::style($st['brand_color'] ?? '');
    ?>
</head>

<body>
    <a class="btn btn-primary skip-link" href="#content"><?= $lang['admin']['skip_to_content'] ?></a>

    <div class="app">
        <aside class="app-sidebar offcanvas-lg offcanvas-start" id="sidebar" tabindex="-1" aria-label="<?= $lang['admin']['navigation'] ?>">
            <a class="app-brand" href="<?= $utils->siteUrl('/admin/index.php') ?>">
                <?php if ($st['website_logo']) : ?>
                    <img src="<?= $utils->html($st['website_logo']) ?>" alt="<?= $utils->html($st['website_name']) ?>">
                <?php else : ?>
                    <i class="bi bi-cloud-arrow-up-fill" aria-hidden="true"></i>
                    <?= $utils->html($st['website_name']) ?>
                <?php endif; ?>
            </a>

            <nav class="app-nav">
                <?php foreach ($navigation as [$nav_group, $nav_links]) : ?>
                    <?php if ($nav_group) : ?>
                        <div class="app-nav-title"><?= $lang['admin'][$nav_group] ?></div>
                    <?php endif; ?>
                    <?php foreach ($nav_links as [$nav_script, $nav_icon, $nav_text]) : ?>
                        <a href="<?= $utils->siteUrl("/{$nav_script}") ?>" <?= dirname($nav_script) === dirname($current_script) ? 'aria-current="page"' : '' ?>>
                            <i class="bi bi-<?= $nav_icon ?>" aria-hidden="true"></i><?= $lang['admin'][$nav_text] ?>
                            <?php if (!empty($nav_counts[$nav_text])) : ?>
                                <span class="nav-count number"><?= $nav_counts[$nav_text] ?></span>
                            <?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            </nav>
        </aside>

        <div class="app-main">
            <header class="app-topbar">
                <button class="btn btn-icon d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#sidebar" aria-controls="sidebar" aria-label="<?= $lang['admin']['navigation'] ?>">
                    <i class="bi bi-list" aria-hidden="true"></i>
                </button>

                <nav class="me-auto" aria-label="<?= $lang['admin']['breadcrumb'] ?>">
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item d-none d-sm-block"><a href="<?= $utils->siteUrl('/admin/index.php') ?>"><?= $lang['navbar']['admin'] ?></a></li>
                        <?php if (isset($page_parent)) : ?>
                            <li class="breadcrumb-item d-none d-sm-block"><a href="<?= $utils->siteUrl($page_parent[0]) ?>"><?= $page_parent[1] ?></a></li>
                        <?php endif; ?>
                        <li class="breadcrumb-item active" aria-current="page"><?= $page_title ?></li>
                    </ol>
                </nav>

                <a class="btn btn-icon" href="<?= $page_url(['theme' => $theme === 'dark' ? 'light' : 'dark']) ?>" title="<?= $lang['theme']['change_theme'] ?>">
                    <i class="bi bi-<?= $theme === 'dark' ? 'sun' : 'moon' ?>" aria-hidden="true"></i>
                    <span class="visually-hidden"><?= $lang['theme']['change_theme'] ?></span>
                </a>

                <div class="dropdown">
                    <button class="btn btn-icon" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="<?= $lang['navbar']['change_language'] ?>">
                        <i class="bi bi-globe2" aria-hidden="true"></i>
                        <span class="visually-hidden"><?= $lang['navbar']['change_language'] ?></span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <?php foreach ($localization->getActiveLanguages() as $nav_language) : ?>
                            <li>
                                <a class="dropdown-item <?= $nav_language->language_code === $localization->getLanguage() ? 'active' : '' ?>" lang="<?= $nav_language->language_code ?>" href="<?= $page_url(['ui_lang' => $nav_language->language_code]) ?>">
                                    <?= $nav_language->language ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>

                <div class="dropdown">
                    <button class="btn btn-icon" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <span class="avatar avatar-sm" aria-hidden="true"><?= $utils->html(mb_substr($data->username, 0, 1)) ?></span>
                        <span class="visually-hidden"><?= $lang['admin']['account_menu'] ?></span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li class="px-3 py-2">
                            <div class="fw-semibold"><?= $utils->html($data->username) ?></div>
                            <div class="small text-secondary"><?= $utils->html($data->email) ?></div>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item" href="<?= $utils->siteUrl('/index.php') ?>"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i><?= $lang['admin']['open_website'] ?></a></li>
                        <li><a class="dropdown-item" href="<?= $utils->siteUrl('/profile/account.php') ?>"><i class="bi bi-person" aria-hidden="true"></i><?= $lang['navbar']['account'] ?></a></li>
                        <li><a class="dropdown-item" href="<?= $utils->siteUrl('/logout.php') ?>"><i class="bi bi-box-arrow-right" aria-hidden="true"></i><?= $lang['navbar']['logout'] ?></a></li>
                    </ul>
                </div>
            </header>

            <main class="app-content" id="content">
                <div class="app-header">
                    <div>
                        <h1><?= $page_title ?></h1>
                        <?php if (isset($page_text)) : ?>
                            <p><?= $page_text ?></p>
                        <?php endif; ?>
                    </div>
                    <?= $page_actions ?? '' ?>
                </div>

                <?php if ($message) : ?>
                    <div class="alert alert-<?= $is_success ? 'success' : 'danger' ?> alert-dismissible d-flex align-items-center gap-2" role="<?= $is_success ? 'status' : 'alert' ?>">
                        <i class="bi bi-<?= $is_success ? 'check-circle' : 'exclamation-triangle' ?>" aria-hidden="true"></i>
                        <?= $message ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="<?= $lang['admin']['close'] ?>"></button>
                    </div>
                <?php endif; ?>
