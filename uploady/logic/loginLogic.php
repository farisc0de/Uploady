<?php

$user = new Uploady\User($db, $utils);
$auth = new Uploady\Auth($db, $utils, $user);
$recaptcha = new Uploady\Recaptcha($settings, 'login_form');
$log = new Uploady\ActivityLog($db);
/** Check if user is already log in */

if (isset($_SESSION['loggedin'])) {
    $utils->redirect($utils->siteUrl("/index.php"));
}

if ($_SERVER['REQUEST_METHOD'] == "POST") {
    if (!$auth->checkToken($_POST['csrf'] ?? '', $_SESSION['csrf'] ?? '')) {
        $error = $lang["general"]["csrf_error"];
        $loginstatus = 0;
    } else {
        $username = $utils->sanitize($_POST['username']);

        $loginstatus = $auth->newLogin($username, $_POST['password']);
    }

    if ($error ?? false) {
        // CSRF validation failed; skip authentication handling.
    } elseif ($loginstatus == 200) {
        if ($recaptcha->isEnabled()) {
            if ($recaptcha->verify()) {
                $_SESSION['isHuman'] = true;
            } else {
                $_SESSION['isHuman'] = false;
                $error = $lang["general"]["recaptcha_failed"];
            }
        }
        if (!isset($error)) {
            $account = $user->getByUsername($username);

            $user->replaceSharedApiKey($account);

            session_regenerate_id();

            $_SESSION['loggedin'] = true;
            $_SESSION['account_id'] = $account->id;
            $user->bindSession($user->get((int) $account->id));
            $_SESSION['username'] = $account->username;
            $_SESSION['user_role'] = $account->role;

            if ($account->otp_status) {
                $utils->redirect($utils->siteUrl("/auth.php"));
            } else {
                $_SESSION['OTP'] = true;
                $log->add('login_success', $account);
                $utils->redirect($utils->siteUrl("/index.php"));
            }
        }
    } elseif ($loginstatus == 401) {
        $error = $lang["general"]["incorrect_creds"];
        $log->addFailedLogin('login_failed', $user->getByUsername($username));
    } elseif ($loginstatus == 403) {
        $error = $lang["general"]['account_locked'];
        $log->addFailedLogin('login_locked', $user->getByUsername($username));
    } elseif ($loginstatus == 405) {
        $error = $lang["general"]['account_not_activated'];
        $can_resend_activation = true;
    } else {
        $error = $lang["general"]['unexpected_error'];
    }
}

$page = "loginPage";
$title = $lang["general"]['login_title'];
