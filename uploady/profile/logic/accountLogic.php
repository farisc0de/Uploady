<?php

$page = 'myaccount';

// Only once after the password was entered
$show_api_key = !empty($_SESSION['show_api_key']);
unset($_SESSION['show_api_key']);
$title = $lang["general"]['edit_account_title'];
