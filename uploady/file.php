<?php

// Sends an uploaded file after checking that it is still available. It is used by
// file.php?id=... and by the direct links in the upload folder (see .htaccess)

$is_direct_link = !isset($_GET['id']);
$download = isset($_GET['download']);

// Embedded images of visitors without a session do not need one
if (isset($_COOKIE[session_name()]) || $download) {
    require_once __DIR__ . '/src/start_session.php';
}

require_once __DIR__ . '/config/config.php';

$handler = new Uploady\Handler\UploadHandler($db);
$access = new Uploady\FileAccess($db, $handler, $utils);

if ($is_direct_link) {
    // The original address is used, because names can have characters like # or %
    $parts = array_map('rawurldecode', explode('/', parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: ''));
    $file = $access->findByPath($parts[count($parts) - 2] ?? '', end($parts));
} else {
    $file = is_string($_GET['id']) ? $handler->getFile($_GET['id']) : null;
}

$not_found = function () use ($is_direct_link, $utils) {
    if (!$is_direct_link && is_string($_GET['id'])) {
        // This page explains that the file is not available
        $utils->redirect($utils->siteUrl('/download.php?file_id=' . urlencode($_GET['id'])));
    }

    http_response_code(404);
    header('Content-Type: text/plain');
    exit('File not found');
};

// This deletes an expired file, so it has to be before the path is checked
$is_available = $file && $access->isAvailable($file);
$data = $file ? json_decode($file->file_data) : null;
$path = $file ? Uploady\FileResponse::findPath($file->user_id, $utils->getStoredFilename($data)) : null;

if (!$path) {
    $not_found();
}

$can_manage = $access->canManage($file, $user);

// Blocking a file also stops downloads that have already started
if ($access->isBlocked($file) && !$can_manage) {
    $not_found();
}

if ($access->isLocked($file) && !$can_manage) {
    // This page asks for the password
    $utils->redirect($utils->siteUrl('/download.php?file_id=' . urlencode($file->file_id)));
}

$is_limited = $access->maxDownloads($file) > 0 && !$can_manage;
$response = new Uploady\FileResponse($path, $data->filename);
$range = $response->range();
$resumes = $range && $range[0] > 0 && $access->canResume($file);

// The owner can still open a file that reached its limit
if (!$is_available && !$resumes && !$can_manage) {
    $not_found();
}

// Showing a file does not count. A limited file is always downloaded, so nobody can
// get around the limit
$download = $download || $is_limited || !$response->isViewable();

if ($download && !$can_manage && !$resumes && $_SERVER['REQUEST_METHOD'] !== 'HEAD') {
    if ($is_limited) {
        // Someone could ask for all parts without counting a complete download
        $range = null;
    }

    if (!$range || $range[0] === 0) {
        if (!$access->countDownload($file)) {
            $not_found();
        }

        if (session_status() !== PHP_SESSION_ACTIVE) {
            require_once __DIR__ . '/src/start_session.php';
        }

        $access->allowResume($file);
    }
}

// Other pages of this visitor would wait until the download is complete
session_write_close();

$response->send($download, $range);
