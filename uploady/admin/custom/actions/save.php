<?php

include_once '../../session.php';

if (!$auth->checkToken($_POST['csrf'] ?? '', $_SESSION['csrf'] ?? '')) {
    http_response_code(403);
    echo "csrf";
    exit;
}

if ($_POST['button'] == "css") {
    file_put_contents(APP_PATH . "/assets/css/custom.css", $_POST['editor']);
}

if ($_POST['button'] == "js") {
    file_put_contents(APP_PATH . "/assets/js/custom.js", $_POST['editor']);
}

echo "success";
