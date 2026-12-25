<?php

$localization = new \Uploady\Localization($db);
$page = new \Uploady\Page($db, $localization);

$page_data = $page->getSlug($_GET['pageid'] ?? 0);
$slug = $page_data->slug ?? null;

if ($slug === null) {
    $utils->redirect($utils->siteUrl('/admin/pages/view.php?msg=error'));
}
