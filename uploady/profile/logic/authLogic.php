<?php

$auth = new \RobThree\Auth\TwoFactorAuth(new \RobThree\Auth\Providers\Qr\BaconQrCodeProvider(format: 'svg'), "Uploady");

$secret = $_SESSION['otp_setup'] ?? $auth->createSecret();
unset($_SESSION['otp_setup']);

// Only once after they were created
$new_backup_codes = $_SESSION['new_backup_codes'] ?? [];
unset($_SESSION['new_backup_codes']);

$count_backup_codes = (new Uploady\BackupCodes($db))->count((int) $data->id);

$title = $lang["general"]["enable_two_factor_title"];
