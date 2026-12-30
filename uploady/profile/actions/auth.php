<?php

include_once '../../session.php';

$otpauth = new \RobThree\Auth\TwoFactorAuth(new \RobThree\Auth\Providers\Qr\BaconQrCodeProvider(format: 'svg'), "Uploady");

$backup_codes = new Uploady\BackupCodes($db);

// The page shows them once
$create_codes = function () use ($backup_codes, $data) {
    $_SESSION['new_backup_codes'] = $backup_codes->create((int) $data->id);

    return $_SESSION['new_backup_codes'] !== [];
};

if ($password_error = $auth->confirmPassword($data, $_POST[isset($_POST['codes']) ? 'codes_password' : 'current_password'] ?? '')) {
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
            $create_codes();
            $msg_code = "two_factor_enabled";
        } else {
            $msg_code = "error";
        }
    }

    if (isset($_POST['codes']) && $data->otp_status) {
        $msg_code = $create_codes() ? 'backup_codes_created' : 'backup_codes_error';

        if ($msg_code === 'backup_codes_created') {
            (new Uploady\ActivityLog($db))->add('account_backup_codes_created', $data);
        }
    }

    if (isset($_POST['disable'])) {
        $backup_codes->delete((int) $data->id);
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
