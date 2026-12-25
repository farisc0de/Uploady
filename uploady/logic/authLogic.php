<?php

$page = "authPage";

$utils = new Uploady\Utils();
$database = new Uploady\Database();
$user = new Uploady\User($database, $utils);
$auth = new Uploady\Auth($database, $utils, $user);

// Check if the user is loggedin
if (!isset($_SESSION['loggedin'])) {
    $utils->redirect($utils->siteUrl("/logout.php"));
} elseif (isset($_SESSION['OTP']) && ($_SESSION['OTP'] == true)) {
    $utils->redirect($utils->siteUrl("/index.php"));
} else {
    $_SESSION['OTP'] = false;
}

$account = $data;
$log = new Uploady\ActivityLog($database);

if ($auth->checkTrustedDeviceToken($account, $_COOKIE['trusted_device'] ?? null)) {
    $auth->resetFailedLogin($account->id);
    $log->add('login_success', $account);
    $user->regenerateSession();
}

$g = new \RobThree\Auth\TwoFactorAuth(new \RobThree\Auth\Providers\Qr\BaconQrCodeProvider(format: 'svg'), "Uploady");

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $code = $utils->sanitize($_POST['otp_code']);

    if (!$auth->registerTwoFAAttempt($account->id)) {
        $error = $lang["general"]["account_locked"];
        $log->addFailedLogin('login_locked', $account);
    } elseif ($g->verifyCode($account->otp_secret, $code)) {
        $auth->resetFailedLogin($account->id);

        if (isset($_POST['remberme'])) {
            $utils->createCookie(
                "trusted_device",
                $auth->generateTrustedDeviceToken($account, time() + 60 * 60 * 24 * 30)
            );
        }

        $log->add('login_success', $account);
        $user->regenerateSession();
    } else {
        $error = $lang["general"]["two_factor_auth_failed"];
        $log->addFailedLogin('login_code_failed', $account);
    }
}

$title = $lang["general"]['two_factor_title'];
