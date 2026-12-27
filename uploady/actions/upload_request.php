<?php

include_once '../session.php';

// The parts of several files arrive at the same time, so they must not wait for each other
session_write_close();

$requests = new Uploady\UploadRequests($db, $utils);
$request = Uploady\UploadRequests::isEnabled($st) ? $requests->findByCode($_POST['request'] ?? null) : null;

if (!$request || !$request->is_open || !$request->is_active || $requests->isLocked($request)) {
    http_response_code(400);
    header("Content-type: application/json; charset=UTF-8");
    echo json_encode(['error' => $lang['general']['request_no_more_files']]);
    exit;
}

(new Uploady\PartUpload($db, $utils, $role, $st, $lang, $request->owner_id, (int) $request->role, $request))->run();
