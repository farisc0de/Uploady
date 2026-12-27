<?php
include_once '../../session.php';

$otpauth = new \RobThree\Auth\TwoFactorAuth(new \RobThree\Auth\Providers\Qr\BaconQrCodeProvider(format: 'svg'), "Uploady");

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if ($auth->checkToken($_POST['csrf'], $_SESSION['csrf']) == false) {
        $msg_code = "csrf";
    } elseif ($password_error = $auth->confirmPassword($data, $_POST['current_password'] ?? '')) {
        $msg_code = $password_error;
    } else {
        $msg_code = 'error';

        if (isset($_POST['enable'])) {
            if ($otpauth->verifyCode($_POST['otp_secret'], $_POST['otp_code'])) {
                $user->update($data->id, [
                    'otp_status' => 1,
                    'otp_secret' => $_POST['otp_secret'],
                ]);
                (new Uploady\ActivityLog($db))->add('account_2fa_enabled', $data);
                $msg_code = "two_factor_enabled";
            } else {
                $msg_code = "error";
            }
        }

        if (isset($_POST['disable'])) {
            $user->update($data->id, [
                'otp_status' => 0,
                'otp_secret' => ''
            ]);
            (new Uploady\ActivityLog($db))->add('account_2fa_disabled', $data);
            $msg_code = "two_factor_disabled";
        }
    }

    // Nobody has to scan the code again after a typing error
    if (
        isset($_POST['enable']) && in_array($msg_code, ['error', 'wrong_password'], true)
        && is_string($_POST['otp_secret'] ?? null) && preg_match('/^[A-Z2-7]{16,64}$/D', $_POST['otp_secret'])
    ) {
        $_SESSION['otp_setup'] = $_POST['otp_secret'];
    }

    $utils->redirect($utils->siteUrl("/profile/auth.php?msg={$msg_code}"));
}
