<?php

$tpl = new Uploady\Template("template/emails");

$utils = new Uploady\Utils();

$database = new Uploady\Database();

$user = new Uploady\User($database, $utils);

if ($_SERVER['REQUEST_METHOD'] == "POST") {
    $username = isset($_POST['email']) ? $utils->sanitize($_POST['email']) : null;

    $rp = new Uploady\ResetPassword($database, $user, $utils, $tpl);

    if (!$auth->checkToken($_POST['csrf'] ?? '', $_SESSION['csrf'] ?? '')) {
        $err = $lang["general"]["csrf_error"];
    } else {
        // Always return the same response regardless of whether the address is
        // registered, to prevent account/email enumeration.
        if (isset($username)) {
            $rp->sendMessage($username);
        }

        $msg = $lang["general"]["forget_password_success"];
    }
}

$page = "forgetPassword";
$title = $lang["general"]['forget_password_title'];
