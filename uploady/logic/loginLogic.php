<?php

$user = new Uploady\User($db, $utils);
$auth = new Uploady\Auth($db, $utils, $user);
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
        if ($settings->getSettingValue('recaptcha_status') == true) {
            $recaptcha = new \ReCaptcha\ReCaptcha($settings->getSettingValue('recaptcha_secret_key'));

            $resp = $recaptcha->setChallengeTimeout(60)
                ->setExpectedAction("login_form")
                ->setScoreThreshold(0.5)
                ->verify($_POST['recaptcha_response'] ?? '', $_SERVER['REMOTE_ADDR']);

            if ($resp->isSuccess()) {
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
            $_SESSION['username'] = $account->username;
            $_SESSION['user_role'] = $account->role;

            if ($account->otp_status) {
                $utils->redirect($utils->siteUrl("/auth.php"));
            } else {
                $_SESSION['OTP'] = true;
                $utils->redirect($utils->siteUrl("/index.php"));
            }
        }
    } elseif ($loginstatus == 401) {
        $error = $lang["general"]["incorrect_creds"];
    } elseif ($loginstatus == 403) {
        $error = $lang["general"]['account_locked'];
    } elseif ($loginstatus == 405) {
        $error = $lang["general"]['account_not_activated'];
    } else {
        $error = $lang["general"]['unexpected_error'];
    }
}

$page = "loginPage";
$title = $lang["general"]['login_title'];
