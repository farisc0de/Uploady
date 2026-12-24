<?php

$user_data = $user->get((int) ($_GET['id'] ?? 0));

if (!$user_data) {
    $utils->redirect($utils->siteUrl('/admin/users/view.php?msg=error'));
}

if (isset($_GET['msg'])) {
    $msg = $_GET['msg'];
}

$roleobj = new Uploady\Role($db, $user);
$roles = $roleobj->getAll();
