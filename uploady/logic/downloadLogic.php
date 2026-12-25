<?php

$handler = new Uploady\Handler\UploadHandler($db);
$access = new Uploady\FileAccess($db, $handler, $utils);

$file = is_string($_GET['file_id'] ?? null) ? $handler->getFile($_GET['file_id']) : null;
$can_manage = $file && $access->canManage($file, $user);

// The owner can still open the page if the download limit is reached
if ($file && !$access->isAvailable($file) && !($can_manage && $handler->fileExist($file->file_id))) {
    $file = null;
}

if ($file) {
    $file_data = json_decode($file->file_data);
    $downloads = (int) $file->downloads;

    // Everybody could save the file from its preview without counting a download
    $has_preview = $can_manage || $access->maxDownloads($file) === 0;
} else {
    http_response_code(404);
}

$page = 'download_file';
$title = $lang["general"]['download_file_title'];
