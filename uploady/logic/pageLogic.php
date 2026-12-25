<?php

$pages = new Uploady\Page($db, $localization);
$slug = is_string($_GET['s'] ?? null) ? $utils->sanitize($_GET['s']) : '';

if (!$pages->isExist($slug)) {
    $utils->redirect($utils->siteUrl("/"));
}

// The English page is better than none
$page_content = $pages->get($slug, $_SESSION['language']) ?: $pages->get($slug, 'en');

if (!$page_content) {
    http_response_code(404);

    $page_content = (object) [
        'title' => $lang["general"]['page_not_found'],
        'content' => "<p>{$lang["general"]['page_not_found_content']}</p>"
    ];
}

$page = $slug;
$title = $page_content->title;
