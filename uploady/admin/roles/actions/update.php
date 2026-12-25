<?php
require_once '../../session.php';

$role = new Uploady\Role($db, $user);

if ($_SERVER['REQUEST_METHOD'] == "POST") {
    $msg_code = "";

    if (!$auth->checkToken($_POST['csrf'], $_SESSION['csrf'])) {
        $utils->redirect($utils->siteUrl(
            "/admin/roles/view.php?msg=csrf"
        ));
    }

    unset($_POST['csrf']);
    $id = (int) $_POST['id'];
    $old_role = (array) $role->get($id);

    $msg_code = !$role->isValidSizeLimit($_POST['size_limit']) ? "invalid_size" : ($role->updateRole(
        $utils->sanitize($_POST['role_name']),
        $utils->sanitize($_POST['size_limit']),
        $id
    ) ? "role_updated" : "error");

    $changes = $msg_code === 'role_updated' ? Uploady\ActivityLog::compare($old_role, [
        'title' => $utils->sanitize($_POST['role_name']),
        'size_limit' => $utils->sanitize($_POST['size_limit']),
    ]) : [];

    if ($changes) {
        (new Uploady\ActivityLog($db))->add('role_updated', $data, $utils->sanitize($_POST['role_name']), $changes);
    }

    $utils->redirect($utils->siteUrl(
        "/admin/roles/view.php?msg=$msg_code"
    ));
}
