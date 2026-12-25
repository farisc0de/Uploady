<?php

include_once '../../session.php';

$loclizer = new Uploady\Localization($db);

$utils = new Uploady\Utils($db);

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!$auth->checkToken($_POST['csrf'], $_SESSION['csrf'])) {
        $utils->redirect(SITE_URL . "/admin/pages/view.php?msg=csrf");
    }

    $slug = $utils->sanitize($_POST['slug']);
    $page = new Uploady\Page($db, $loclizer);

    if ($slug == "" || $page->isExist($slug)) {
        $utils->redirect($utils->siteUrl("/admin/pages/view.php?msg=" . ($slug == "" ? "error" : "already_exists")));
    }

    $id = $page->add($slug);
    $page->setInMenu($id, !empty($_POST['in_menu']));
    (new Uploady\ActivityLog($db))->add('page_created', $data, $slug);

    // The content can also be added later
    if (is_string($_POST['title'] ?? null) && trim($_POST['title']) !== '' && ctype_digit($_POST['lang_id'] ?? '')) {
        (new Uploady\PageTranslation($db))->addTranslation(['page_id' => $id] + $_POST);
        $utils->redirect($utils->siteUrl("/admin/pages/view.php?msg=page_published"));
    }

    $utils->redirect($utils->siteUrl("/admin/pages/view.php?msg=page_created"));
}
