<?php

require_once '../../session.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!$auth->checkToken($_POST['csrf'] ?? '', $_SESSION['csrf'])) {
        $utils->redirect($utils->siteUrl('/admin/roles/view.php?msg=csrf'));
    }

    $selected = array_map('intval', (array) ($_POST['roleid'] ?? []));

    foreach ($role->getAllWithUsers() as $r) {
        if (!in_array((int) $r->id, $selected, true)) {
            continue;
        }

        if (!$role->canDelete($r)) {
            $utils->redirect($utils->siteUrl('/admin/roles/view.php?msg=role_in_use'));
        }

        $role->deleteRole($r->id);
        (new Uploady\ActivityLog($db))->add('role_deleted', $data, $r->title);
    }

    $utils->redirect($utils->siteUrl('/admin/roles/view.php?msg=role_deleted'));
}
