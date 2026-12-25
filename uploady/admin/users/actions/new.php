<?php

include_once '../../session.php';

$upload = new \Farisc0de\PhpFileUploading\Upload(new \Farisc0de\PhpFileUploading\Utility());

$upload->generateUserID(true);

$msg = 'error';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    if (!$auth->checkToken($_POST['csrf'], $_SESSION['csrf'])) {
        $utils->redirect($utils->siteUrl("/admin/users/view.php?msg=csrf"));
    }

    $username = $utils->sanitize($_POST['username']);
    $email = $utils->sanitize($_POST['email']);
    $password = $utils->sanitize($_POST['password']);

    $account_error = $user->validateAccount($username, $email);

    if ($account_error) {
        $msg = $account_error;
    } elseif (
        $password != "" && $user->add([
            'username' => $username,
            'email' => $email,
            'password' => password_hash($password, PASSWORD_BCRYPT),
            'user_id' => $upload->getUserID(),
            'api_key' => bin2hex(random_bytes(16)),
            'role' => (int) $_POST['role'],
            'is_active' => (int) $_POST['is_active']
        ])
    ) {
        $msg = 'user_created';
        (new Uploady\ActivityLog($db))->add('user_created', $data, $username, [['role', $role->get((int) $_POST['role'])->title ?? '']]);
    }
}

$utils->redirect($utils->siteUrl("/admin/users/view.php?&msg={$msg}"));
