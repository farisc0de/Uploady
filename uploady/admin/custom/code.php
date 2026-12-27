<?php

// Send an earlier version to the editor, or the code of the preview to the browser of the admin

include_once '../session.php';

$custom_code = new Uploady\CustomCode($db);
$type = $_GET['preview'] ?? null;
$code = isset($_GET['version']) ? $custom_code->getVersion($_GET['version'])->code ?? null : null;
$content_type = 'text/plain';

if (in_array($type, ['css', 'js'], true)) {
    $code = $custom_code->getPreview($type);
    $content_type = $type === 'css' ? 'text/css' : 'text/javascript';
}

if ($code === null) {
    http_response_code(404);
    exit;
}

header("Content-Type: {$content_type}; charset=UTF-8");
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

echo $code;
