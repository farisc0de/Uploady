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

    // The activation link must not work again after an admin deactivates the account
    if ($account && ($account->is_active || !empty($user_array['is_active']))) {
        $user_array['activation_hash'] = null;
    }

    $msg_code = $account
        ? $user->validateAccount($user_array['username'], $user_array['email'], $account)
        : "error";

    // Somebody with a stolen session must not be able to take over the account of the admin
    if ($id == $data->id && (isset($user_array['password']) || $user_array['email'] !== $data->email)) {
        $msg_code ??= $auth->confirmPassword($data, $_POST['current_password'] ?? '');
    }

    $msg_code ??= $user->update($id, $user_array) ? "user_updated" : "error";

    if ($msg_code === 'user_updated') {
        unset($user_array['activation_hash']);

        // The names of the roles are easier to read than their ids
        $changes = array_map(fn($change) => $change[0] !== 'role' ? $change : [
            'role',
            $role->get((int) $change[1])->title ?? $change[1],
            $role->get((int) $change[2])->title ?? $change[2],
        ], Uploady\ActivityLog::compare((array) $account, $user_array, ['password']));

        if ($changes) {
            (new Uploady\ActivityLog($db))->add('user_updated', $data, $user_array['username'], $changes);
        }
    }

    $utils->redirect($utils->siteUrl(
        "/admin/users/view.php?&msg={$msg_code}"
    ));
}
