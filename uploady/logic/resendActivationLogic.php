<?php

if (isset($_SESSION['loggedin'])) {
    $utils->redirect($utils->siteUrl("/index.php"));
}

$recaptcha = new Uploady\Recaptcha($settings, 'resend_activation');

if ($_SERVER['REQUEST_METHOD'] == "POST") {
    $limiter = new Uploady\RateLimiter($db);
    $visitor = (new Uploady\DataCollection())->collectIP();

    if (!$auth->checkToken($_POST['csrf'] ?? '', $_SESSION['csrf'] ?? '')) {
        $error = $lang["general"]["csrf_error"];
    } elseif (!$recaptcha->verify()) {
        $error = $lang["general"]["recaptcha_failed"];
    } elseif (!$limiter->allow('activation_visitor', $visitor, 10)) {
        $error = $lang["general"]["too_many_requests"];
    } else {
        $activation = new Uploady\Activation(
            $db,
            $user,
            $utils,
            new Uploady\Template('template/emails'),
            $lang["general"]['activation_email_subject']
        );

        $email = $_POST['email'] ?? '';

        $activation->resend(is_string($email) ? $utils->sanitize($email) : '');

        // The same for every address, so it does not reveal who has an account
        $msg = $lang["general"]["resend_activation_success"];
    }
}

$page = "resendActivation";
$title = $lang["general"]['resend_activation_title'];
