<?php

$role = new Uploady\Role($db, $user);

$role_data = $role->get($_GET['id'] ?? 0);

if (!$role_data) {
    $utils->redirect($utils->siteUrl('/admin/roles/view.php?msg=error'));
}
