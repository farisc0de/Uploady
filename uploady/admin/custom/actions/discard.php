<?php

include_once '../../session.php';

$type = $_POST['type'] ?? null;

if (!in_array($type, Uploady\CustomCode::TYPES, true)) {
    $utils->redirect($utils->siteUrl('/admin/custom/view.php?msg=error'));
}

(new Uploady\CustomCode($db))->deleteDraft($type);

$utils->redirect($utils->siteUrl('/admin/custom/view.php?msg=draft_deleted'));
