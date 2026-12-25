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
    $current = $page->getSlug($_POST['pageid']);

    if (!$current || $slug == "") {
        $utils->redirect($utils->siteUrl("/admin/pages/view.php?msg=error"));
    }

    if ($slug !== $current->slug && $page->isExist($slug)) {
        $utils->redirect($utils->siteUrl("/admin/pages/view.php?msg=already_exists"));
    }

    $page->update($_POST['pageid'], $slug);

    if (isset($_POST['in_menu'])) {
        $page->setInMenu($_POST['pageid'], $_POST['in_menu'] == 1);
    }

    $utils->redirect(SITE_URL . "/admin/pages/view.php?msg=page_updated");
}
