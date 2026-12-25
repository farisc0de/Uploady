<?php

if ($settings->getSettingValue("disable_signup") == true) {
    $utils->redirect($utils->siteUrl("/login.php"));
}

if (isset($_SESSION['loggedin'])) {
    $utils->redirect($utils->siteUrl("/index.php"));
}

$upload = new \Farisc0de\PhpFileUploading\Upload(new \Farisc0de\PhpFileUploading\Utility());

$recaptcha = new Uploady\Recaptcha($settings, 'login_form');

$activation = new Uploady\Activation(
    $db,
    $user,
    $utils,
    new Uploady\Template('template/emails'),
    $lang["general"]['activation_email_subject']
);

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
        if (!$recaptcha->verify()) {
            $error = $lang["general"]["recaptcha_failed"];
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

            (new Uploady\ActivityLog($db))->add('account_created', $user->getByUsername($username) ?: null);

            if ($activation->sendEmail($username, $email, $token)) {
                $msg = $lang["general"]['signup_success'];
            } else {
                $error = $lang["general"]['signup_email_failed'];
                $can_resend_activation = true;
            }
        }
    }
}

$page = "signupPage";
$title = $lang["general"]['signup_title'];
