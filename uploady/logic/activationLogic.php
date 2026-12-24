<?php

$token = $utils->sanitize($_GET['token'] ?? '');

$activated = $token && $user->activate($token);

$msg = $lang["general"][$activated ? "account_activation_success" : "account_activation_failed"];

$page = 'activation';
$title = $lang["general"]['activation_title'];
