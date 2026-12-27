<?php

include_once '../../session.php';

$type = $_POST['button'] ?? '';

$saved = in_array($type, ['css', 'js'], true)
    && is_string($_POST['editor'] ?? null)
    && Uploady\CustomFiles::save("custom.{$type}", $_POST['editor']);

if ($saved) {
    (new Uploady\ActivityLog($db))->add('custom_code_updated', $data, "custom.{$type}");
}

echo $saved ? "success" : "error";
