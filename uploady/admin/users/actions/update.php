<?php
require_once '../../session.php';

if ($_SERVER['REQUEST_METHOD'] == "POST") {
    if (!$auth->checkToken($_POST['csrf'], $_SESSION['csrf'])) {
        $utils->redirect($utils->siteUrl(
            "/admin/users/view.php?&msg=csrf"
        ));
    }

    $id = (int) $_POST['id'];
    $account = $user->get($id);

    $user_array = [
        'username' => $utils->sanitize($_POST['username']),
        'email' => $utils->sanitize($_POST['email'])
    ];

    if (!empty($_POST['password'])) {
        $user_array['password'] = password_hash($utils->sanitize($_POST['password']), PASSWORD_BCRYPT);
    }

    foreach (['role', 'is_active'] as $key) {
        // Admins can't lock themselves out
        if (isset($_POST[$key]) && $id != $data->id) {
            $user_array[$key] = (int) $_POST[$key];
        }
    }

    $msg_code = $account
        ? $user->validateAccount($user_array['username'], $user_array['email'], $account)
        : "error";

    $msg_code ??= $user->update($id, $user_array) ? "user_updated" : "error";

    $utils->redirect($utils->siteUrl(
        "/admin/users/view.php?&msg={$msg_code}"
    ));
}
