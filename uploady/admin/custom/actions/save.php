<?php

include_once '../../session.php';

$type = $_POST['button'] ?? '';
$code = $_POST['editor'] ?? null;
$is_saved = Uploady\CustomCode::isValid($type, $code) && (new Uploady\CustomCode($db))->publish($type, $code, $data->username);

if ($is_saved) {
    (new Uploady\ActivityLog($db))->add('custom_code_updated', $data, Uploady\CustomFiles::codeName($type));
}

echo $is_saved ? "success" : "error";
