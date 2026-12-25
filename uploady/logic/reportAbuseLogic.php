<?php

$handler = new Uploady\Handler\UploadHandler($db);

$fileID = is_string($_GET['file_id'] ?? null) ? $utils->sanitize($_GET['file_id']) : '';
$reported_file = $handler->getFile($fileID);
$reported_name = $reported_file ? json_decode($reported_file->file_data)->filename : null;

$recaptcha = new Uploady\Recaptcha($settings, 'report_abuse');

$title = $lang["general"]['report_abuse'];
