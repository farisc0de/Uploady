<?php

$localization = new \Uploady\Localization($db);
$page = new \Uploady\Page($db, $localization);

$slug = $page->getSlug($_GET['pageid'] ?? 0)->slug ?? null;

if ($slug === null) {
    $utils->redirect($utils->siteUrl('/admin/pages/view.php?msg=error'));
}
