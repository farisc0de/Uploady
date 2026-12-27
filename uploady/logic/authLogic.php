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

$use_backup_code = isset($_GET['backup']);
$g = new \RobThree\Auth\TwoFactorAuth(new \RobThree\Auth\Providers\Qr\BaconQrCodeProvider(format: 'svg'), "Uploady");

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $code = is_string($_POST['otp_code'] ?? null) ? $utils->sanitize($_POST['otp_code']) : '';

    if (!$auth->registerTwoFAAttempt($account->id)) {
        $error = $lang["general"]["account_locked"];
        $log->addFailedLogin('login_locked', $account);
    } elseif ($use_backup_code) {
        if ((new Uploady\BackupCodes($database))->use((int) $account->id, $_POST['backup_code'] ?? '')) {
            $auth->resetFailedLogin($account->id);
            $log->add('login_backup_code', $account);

            // The phone may be lost, so this page shows what can be done now
            $user->regenerateSession('/profile/auth.php?msg=backup_code_used');
        }

        $error = $lang["general"]["backup_code_wrong"];
        $log->addFailedLogin('login_code_failed', $account);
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
