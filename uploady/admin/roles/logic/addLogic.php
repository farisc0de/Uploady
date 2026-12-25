<?php

$role = new Uploady\Role($db, $user);

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!$auth->checkToken($_POST['csrf'], $_SESSION['csrf'])) {
        $msg = 'csrf';
    } elseif (!$role->isValidSizeLimit($_POST['size_limit'])) {
        $msg = 'invalid_size';
    } else {
        $msg = $role->createRole(
            $utils->sanitize($_POST['role_name']),
            $utils->sanitize($_POST['size_limit'])
        ) ? 'role_created' : 'error';

        if ($msg === 'role_created') {
            (new Uploady\ActivityLog($db))->add('role_created', $data, $utils->sanitize($_POST['role_name']), [['size_limit', $utils->sanitize($_POST['size_limit'])]]);
        }
    }

    $utils->redirect($utils->siteUrl("/admin/roles/view.php?msg={$msg}"));
}
