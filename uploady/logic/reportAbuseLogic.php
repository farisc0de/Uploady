<?php

$handler = new Uploady\Handler\UploadHandler($db);

$fileID = is_string($_GET['file_id'] ?? null) ? $utils->sanitize($_GET['file_id']) : '';
$reported_file = $handler->getFile($fileID);

// The name of a file with a password is secret
$is_name_public = $reported_file && !$reported_file->is_banned
    && !(new Uploady\FileAccess($db, $handler, $utils))->isLocked($reported_file);
$reported_name = $is_name_public ? json_decode($reported_file->file_data)->filename : null;

$recaptcha = new Uploady\Recaptcha($settings, 'report_abuse');

$title = $lang["general"]['report_abuse'];
