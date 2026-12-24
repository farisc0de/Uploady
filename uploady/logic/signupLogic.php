<?php

if ($settings->getSettingValue("disable_signup") == true) {
    $utils->redirect($utils->siteUrl("/login.php"));
}

if (isset($_SESSION['loggedin'])) {
    $utils->redirect($utils->siteUrl("/index.php"));
}

$upload = new \Farisc0de\PhpFileUploading\Upload(new \Farisc0de\PhpFileUploading\Utility());

$mailer = new Uploady\Mailer($db);

$tpl = new Uploady\Template('template/emails');

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = $utils->sanitize($_POST['username']);
    $email = $utils->sanitize($_POST['email']);
    $password = $utils->sanitize($_POST['password']);

    if (!$auth->checkToken($_POST['csrf'] ?? '', $_SESSION['csrf'] ?? '')) {
        $error = $lang["general"]["csrf_error"];
    } elseif ($password == "") {
        $error = $lang["general"]['enter_password'];
    } elseif ($account_error = $user->validateAccount($username, $email)) {
        $error = $lang["general"][[
            'invalid_username' => 'invalid_username',
            'invalid_email' => 'no_valid_email',
            'already_exists' => 'user_already_exist'
        ][$account_error]];
    } else {
        if ($settings->getSettingValue('recaptcha_status') == true) {
            $recaptcha = new \ReCaptcha\ReCaptcha($settings->getSettingValue('recaptcha_secret_key'));

            $resp = $recaptcha->setChallengeTimeout(60)
                ->setExpectedAction("login_form")
                ->setScoreThreshold(0.5)
                ->verify($_POST['recaptcha_response'] ?? '', $_SERVER['REMOTE_ADDR']);

            if (!$resp->isSuccess()) {
                $error = $lang["general"]["recaptcha_failed"];
            }
        }

        if (!isset($error)) {
            $token = bin2hex(random_bytes(16));

            $hash = hash("sha256", $token);

            $upload->generateUserID();

            // A second signup in the same browser must not share the files of the first
            if ($user->countByUserId($upload->getUserID()) > 0) {
                $upload->generateUserID(true);
            }

            $user->add([
                'username' => $username,
                'email' => $email,
                'password' => password_hash($password, PASSWORD_BCRYPT),
                'user_id' => $upload->getUserID(),
                "api_key" => bin2hex(random_bytes(16)),
                'activation_hash' => $hash,
                'is_active' => 0
            ]);

            $sent = $mailer->sendMessage(
                $email,
                $lang["general"]['activation_email_subject'],
                $tpl->loadTemplate('activation_email', [
                    'username' => $username,
                    'activation_url' => $utils->siteUrl("/activate.php?token=$token")
                ])
            );

            if ($sent) {
                $msg = $lang["general"]['signup_success'];
            } else {
                $error = $lang["general"]['signup_email_failed'] ?? 'Your account has been created, but we could not send the activation email. Please contact the site administrator to activate your account.';
            }
        }
    }
}

$page = "signupPage";
$title = $lang["general"]['signup_title'];
