<?php

require_once '../../session.php';

$role = new Uploady\Role($db, $user);

$msg_code = "";

unset($_POST['csrf']);
$id = (int) $_POST['id'];
$old_role = (array) $role->get($id);
$storage_limit = $_POST['storage_limit'] ?? $old_role['storage_limit'] ?? '';
$storage_limit = is_string($storage_limit) ? trim($storage_limit) : null;
$max_days = $role->parseMaxDays($_POST['max_days'] ?? $old_role['max_days'] ?? '');
$is_valid = $role->isValidSizeLimit($_POST['size_limit']) && $role->isValidStorageLimit($storage_limit);

if (!$is_valid) {
    $msg_code = "invalid_size";
} elseif ($max_days === null) {
    $msg_code = "invalid_days";
} else {
    $msg_code = $role->updateRole(
        $utils->sanitize($_POST['role_name']),
        $utils->sanitize($_POST['size_limit']),
        $storage_limit,
        $max_days,
        $id
    ) ? "role_updated" : "error";
}

$changes = $msg_code === 'role_updated' ? Uploady\ActivityLog::compare(['max_days' => ($old_role['max_days'] ?? 0) ?: ''] + $old_role, [
    'title' => $utils->sanitize($_POST['role_name']),
    'size_limit' => $utils->sanitize($_POST['size_limit']),
    'storage_limit' => $storage_limit,
    'max_days' => $max_days ?: '',
]) : [];

if ($changes) {
    (new Uploady\ActivityLog($db))->add('role_updated', $data, $utils->sanitize($_POST['role_name']), $changes);
}

$utils->redirect($utils->siteUrl(
    "/admin/roles/view.php?msg=$msg_code"
));
