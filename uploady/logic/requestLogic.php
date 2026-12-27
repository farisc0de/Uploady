<?php

$requests = new Uploady\UploadRequests($db, $utils);
$request = Uploady\UploadRequests::isEnabled($st) ? $requests->findByCode($_GET['r'] ?? null) : null;

// Nobody learns if a link never existed or was closed
if ($request && Uploady\UploadRequests::getStatus($request) !== 'open') {
    $request = null;
}

$page = 'request';
$is_locked = $request && $requests->isLocked($request);

if (!$request) {
    http_response_code(404);
    $title = $lang['general']['request_unavailable'];
} elseif ($is_locked) {
    $title = $lang['general']['request_locked'];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!$auth->checkToken($_POST['csrf'] ?? '', $_SESSION['csrf'] ?? '')) {
            $error = $lang['general']['csrf_error'];
        } else {
            $is_open = $requests->unlock(
                $request,
                is_string($_POST['password'] ?? null) ? $_POST['password'] : '',
                (new Uploady\DataCollection())->collectIP()
            );

            if ($is_open) {
                $utils->redirect($utils->siteUrl("/request.php?r={$request->code}"));
            }

            $error = $lang['general'][$is_open === null ? 'too_many_passwords' : 'wrong_password'];
        }
    }
} else {
    $title = $request->title;

    $size_limit = $role->get((int) $request->role)->size_limit ?? MAX_SIZE;
    $max_bytes = Uploady\FileTypes::maxSize($size_limit, true);
    $max_size = Uploady\FileTypes::maxSizeText($size_limit, true);

    $facts = array_filter([
        'person' => str_replace('{name}', '<bdi>' . $utils->html($request->username) . '</bdi>', $lang['general']['request_owner']),
        'calendar3' => $request->expires_at ? str_replace('{date}', '<span dir="ltr">' . date('Y-m-d', (int) $request->expires_at) . '</span>', $lang['general']['request_until_date']) : null,
        'files' => $request->max_files ? str_replace('{count}', $request->max_files - $request->received, $lang['general']['request_files_left']) : null,
    ]);
}
