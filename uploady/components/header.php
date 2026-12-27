<?php

// The top of every public page.
// $title: the title of the page, $page: its name in the navigation,
// $page_scripts: more files from the assets folder,
// $band: the heading at the top [title, text, back => [address, text], actions => HTML,
// is_dark], $full_width: the page creates its own containers

// The address of this page with other parameters
$page_url = fn($changes) => '?' . $utils->html(http_build_query(
    $changes + array_diff_key($_GET, ['msg' => 1, 'success' => 1, 'theme' => 1, 'lang' => 1, 'safe' => 1, 'preview' => 1])
));

// The account is not known before the 2FA code is entered
$is_logged_in = isset($_SESSION['loggedin'], $data) && !empty($_SESSION['OTP']);
$can_sign_up = !$settings->getSettingValue('disable_signup');

$site_name = $utils->html($st['website_name']);
$page_title = $utils->html(html_entity_decode($title, ENT_QUOTES));

// What was sent with a form, to show it again after an error
$sent = fn($key) => is_string($_POST[$key] ?? null) ? htmlspecialchars($_POST[$key], ENT_QUOTES, 'UTF-8') : '';
$password_texts = [$lang['general']['show_password'], $lang['general']['hide_password']];

// Only pages with content are shown
$menu_pages = (new Uploady\Page($db, $localization))->getMenu($language);
$page_link = fn($slug) => $utils->siteUrl('/page.php?s=' . urlencode(html_entity_decode($slug, ENT_QUOTES)));

// The attributes of a share button, or an empty text if sharing is turned off.
// The name of a file with a password is not shared, because it is secret
$can_share = ($st['sharing_status'] ?? 1) == 1;
$needs_share_dialog = false;
$share = function ($link, $name) use ($utils, $can_share, &$needs_share_dialog) {
    $needs_share_dialog = $can_share;

    return $can_share ? "data-share=\"{$link}\" data-share-title=\"{$utils->html($name)}\"" : '';
};

$site_links = array_filter([
    'index' => [$utils->siteUrl('/index.php'), $lang['navbar']['upload']],
    'myFiles' => $is_logged_in ? [$utils->siteUrl('/profile/my_files.php'), $lang['navbar']['my_files']] : null,
    'about' => isset($menu_pages['about']) ? [$page_link('about'), $utils->html($menu_pages['about'])] : null,
]);

// The code for the head can have scripts too. If this is a page with a password is only known
// at the end, so the code is added then
$head_marker = '';
$head_code = match (true) {
    $is_safe_mode => '',
    $is_code_preview => (new Uploady\CustomCode($db))->getPreview('head'),
    default => Uploady\CustomFiles::code('head'),
};

if (trim($head_code) !== '') {
    $head_marker = '<!-- ' . bin2hex(random_bytes(16)) . ' -->';

    ob_start(fn($html) => str_replace(
        $head_marker,
        Uploady\CustomFiles::isPrivatePage($current_script) ? '' : $head_code,
        $html
    ));
}
?>
<!DOCTYPE html>
<html dir="<?= $direction ?>" lang="<?= $language ?>" data-bs-theme="<?= $theme ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php // Scripts on the next page and other websites do not get the full address of this page ?>
    <meta name="referrer" content="strict-origin">
    <meta name="description" content="<?= $utils->html($st['description']) ?>">
    <meta name="keywords" content="<?= $utils->html($st['keywords']) ?>">
    <meta name="author" content="<?= $utils->html($st['owner_name']) ?>">
    <meta property="og:title" content="<?= $page_title ?>">
    <meta property="og:site_name" content="<?= $site_name ?>">
    <title><?= $page_title ?> - <?= $site_name ?></title>
    <link rel="icon" href="<?= $utils->html($st['website_favicon'] ?: $utils->siteUrl('/favicon.png')) ?>">
    <?php
    $utils->style('vendor/bootstrap/bootstrap' . ($direction === 'rtl' ? '.rtl' : '') . '.min.css');
    $utils->style('vendor/bootstrap-icons/bootstrap-icons.min.css');
    $utils->style('css/app.css');
    $utils->style('css/website.css');
    array_map([$utils, 'style'], $page_styles ?? []);
    echo Uploady\BrandColor::style($st['brand_color'] ?? '');

    if (!$is_safe_mode) {
        $utils->style($utils->siteUrl($is_code_preview ? '/admin/custom/code.php?preview=css' : Uploady\CustomFiles::codeUrl('css')));
    }

    echo $head_marker;
    ?>
</head>

<body class="site">
    <a class="btn btn-primary skip-link" href="#content"><?= $lang['admin']['skip_to_content'] ?></a>

    <header class="site-header">
        <div class="site-width">
            <a class="app-brand" href="<?= $utils->siteUrl('/index.php') ?>">
                <?php if ($st['website_logo']) : ?>
                    <img src="<?= $utils->html($st['website_logo']) ?>" alt="<?= $site_name ?>">
                <?php else : ?>
                    <i class="bi bi-cloud-arrow-up-fill" aria-hidden="true"></i><?= $site_name ?>
                <?php endif; ?>
            </a>

            <nav class="site-nav" aria-label="<?= $lang['admin']['navigation'] ?>">
                <?php foreach ($site_links as $link_page => [$link_url, $link_text]) : ?>
                    <a href="<?= $link_url ?>" <?= $page === $link_page ? 'aria-current="page"' : '' ?>><?= $link_text ?></a>
                <?php endforeach; ?>
            </nav>

            <a class="btn btn-icon" href="<?= $page_url(['theme' => $theme === 'dark' ? 'light' : 'dark']) ?>" title="<?= $lang['theme']['change_theme'] ?>">
                <i class="bi bi-<?= $theme === 'dark' ? 'sun' : 'moon' ?>" aria-hidden="true"></i>
                <span class="visually-hidden"><?= $lang['theme']['change_theme'] ?></span>
            </a>

            <?php $active_languages = $localization->getActiveLanguages(); ?>
            <?php if (count($active_languages) > 1) : ?>
                <div class="dropdown">
                    <button class="btn btn-icon" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="<?= $lang['navbar']['change_language'] ?>">
                        <i class="bi bi-globe2" aria-hidden="true"></i>
                        <span class="visually-hidden"><?= $lang['navbar']['change_language'] ?></span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <?php foreach ($active_languages as $link_language) : ?>
                            <li>
                                <a class="dropdown-item <?= $link_language->language_code === $language ? 'active' : '' ?>" lang="<?= $link_language->language_code ?>" href="<?= $page_url(['lang' => $link_language->language_code]) ?>">
                                    <?= $utils->html($link_language->language) ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <?php if ($is_logged_in) : ?>
                <div class="dropdown">
                    <button class="btn btn-icon" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <span class="avatar avatar-sm" aria-hidden="true"><?= $utils->html(mb_substr(html_entity_decode($data->username, ENT_QUOTES), 0, 1)) ?></span>
                        <span class="visually-hidden"><?= $lang['admin']['account_menu'] ?></span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li class="px-3 py-2">
                            <div class="fw-semibold"><?= $utils->html($data->username) ?></div>
                            <div class="small text-secondary"><?= $utils->html($data->email) ?></div>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item" href="<?= $utils->siteUrl('/profile/my_files.php') ?>"><i class="bi bi-folder2" aria-hidden="true"></i><?= $lang['navbar']['my_files'] ?></a></li>
                        <?php if (Uploady\UploadRequests::isEnabled($st)) : ?>
                            <li><a class="dropdown-item" href="<?= $utils->siteUrl('/profile/requests.php') ?>"><i class="bi bi-inbox" aria-hidden="true"></i><?= $lang['general']['requests'] ?></a></li>
                        <?php endif; ?>
                        <li><a class="dropdown-item" href="<?= $utils->siteUrl('/profile/account.php') ?>"><i class="bi bi-person" aria-hidden="true"></i><?= $lang['navbar']['account'] ?></a></li>
                        <?php if ($data->role == 3) : ?>
                            <li><a class="dropdown-item" href="<?= $utils->siteUrl('/admin/index.php') ?>"><i class="bi bi-speedometer2" aria-hidden="true"></i><?= $lang['navbar']['admin'] ?></a></li>
                        <?php endif; ?>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item" href="<?= $utils->siteUrl('/logout.php') ?>"><i class="bi bi-box-arrow-right" aria-hidden="true"></i><?= $lang['navbar']['logout'] ?></a></li>
                    </ul>
                </div>
            <?php elseif (isset($_SESSION['loggedin'])) : ?>
                <a class="btn btn-default" href="<?= $utils->siteUrl('/logout.php') ?>"><?= $lang['navbar']['logout'] ?></a>
            <?php else : ?>
                <a class="btn btn-default" href="<?= $utils->siteUrl('/login.php') ?>"><?= $lang['navbar']['login'] ?></a>
                <?php if ($can_sign_up) : ?>
                    <a class="btn btn-primary d-none d-sm-inline-block" href="<?= $utils->siteUrl('/signup.php') ?>"><?= $lang['navbar']['signup'] ?></a>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </header>

    <main id="content">
        <?php if ($is_code_preview) : ?>
            <div class="safe-mode" role="status">
                <i class="bi bi-eye" aria-hidden="true"></i>
                <span><?= $lang['admin']['code_preview_text'] ?></span>
                <a href="<?= $utils->siteUrl('/admin/custom/view.php') ?>"><?= $lang['admin']['code_preview_back'] ?></a>
                <a href="<?= $page_url(['preview' => 0]) ?>"><?= $lang['admin']['code_preview_end'] ?></a>
            </div>
        <?php elseif ($is_safe_mode) : ?>
            <div class="safe-mode" role="status">
                <i class="bi bi-shield-check" aria-hidden="true"></i>
                <span><?= $lang['general']['safe_mode'] ?></span>
                <a href="<?= $page_url(['safe' => 0]) ?>"><?= $lang['general']['safe_mode_end'] ?></a>
            </div>
        <?php endif; ?>
        <?php if (isset($band)) : ?>
            <div class="band <?= empty($band['is_dark']) ? '' : 'band-dark' ?>">
                <div class="site-width">
                    <div class="band-text">
                        <?php if (isset($band['back'])) : ?>
                            <a class="back-link" href="<?= $utils->siteUrl($band['back'][0]) ?>"><?= $band['back'][1] ?></a>
                        <?php endif; ?>
                        <h1><?= $utils->html($band['title']) ?></h1>
                        <?php if (!empty($band['text'])) : ?>
                            <p><?= $band['text'] ?></p>
                        <?php endif; ?>
                    </div>
                    <?= $band['actions'] ?? '' ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if (empty($full_width)) : ?>
            <div class="site-main site-width">
        <?php endif; ?>
