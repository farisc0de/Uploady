<?php

$auth = new \RobThree\Auth\TwoFactorAuth(new \RobThree\Auth\Providers\Qr\BaconQrCodeProvider(format: 'svg'), "Uploady");

$secret = $_SESSION['otp_setup'] ?? $auth->createSecret();
unset($_SESSION['otp_setup']);

$title = $lang["general"]["enable_two_factor_title"];
