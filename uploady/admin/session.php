<?php

require_once dirname(__DIR__) . '/src/start_session.php';

require_once dirname(__FILE__, 2) . '/config/config.php';

$db = new Uploady\Database();

$utils = new Uploady\Utils();

$user = new Uploady\User($db, $utils);

$auth = new Uploady\Auth($db, $utils, $user);

$settings = new Uploady\Settings($db);

$st = $settings->getSettings();

if (isset($_SESSION)) {
    if (!isset($_SESSION['loggedin'])) {
        $utils->redirect($utils->siteUrl("/login.php"));
    }

    $data = $user->getSessionAccount();

    // The account was deleted or deactivated after the login
    if (!$data) {
        $utils->redirect($utils->siteUrl('/logout.php'));
    }

    $username = $_SESSION['username'] = $data->username;

    if ($username != null) {
        if (!isset($_SESSION['current_ip'])) {
            $_SESSION['current_ip'] = $utils->sanitize($_SERVER['REMOTE_ADDR']);
        }

        if (!(isset($_SESSION['csrf']))) {
            $auth->generateSessionToken();
        }

        if ($data->otp_status && empty($_SESSION['OTP'])) {
            $utils->redirect($utils->siteUrl("/auth.php"));
        }

        if (isset($_SESSION['isHuman'])) {
            if ($_SESSION['isHuman'] == false) {
                $utils->redirect($utils->siteUrl('/logout.php'));
            }
        }

        if ($data->role != 3) {
            $utils->redirect($utils->siteUrl('/index.php'));
        }
    } else {
        $utils->redirect($utils->siteUrl("/login.php"));
    }
}

// Some pages use "lang" for the language that is edited
$language_parameter = 'ui_lang';

require_once dirname(__DIR__) . '/src/preferences.php';

if (!$is_database_ready) {
    include_once __DIR__ . '/components/database-update.php';
    exit;
}

(new Uploady\RequestGuard($auth, $utils))->check($current_script, $data ?? null, $lang);
