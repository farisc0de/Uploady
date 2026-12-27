<?php

include_once '../../session.php';

$localization = new \Uploady\Localization($db);
$page = new \Uploady\Page($db, $localization);


foreach ($_POST['slug'] ?? [] as $slug) {
    if (!$page->delete($slug)) {
        $utils->redirect(SITE_URL . "/admin/pages/view.php?msg=forbidden");
    }

    (new Uploady\ActivityLog($db))->add('page_deleted', $data, $slug);
}

$utils->redirect(SITE_URL . "/admin/pages/view.php?msg=page_deleted");
