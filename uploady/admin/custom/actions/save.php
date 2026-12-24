<?php

include_once '../../session.php';

if (!$auth->checkToken($_POST['csrf'] ?? '', $_SESSION['csrf'] ?? '')) {
    http_response_code(403);
    echo "csrf";
    exit;
}

$type = $_POST['button'] ?? '';

$saved = in_array($type, ['css', 'js'], true)
    && is_string($_POST['editor'] ?? null)
    && Uploady\CustomFiles::save("custom.{$type}", $_POST['editor']);

echo $saved ? "success" : "error";
