<?php

include_once '../../session.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!$auth->checkToken($_POST['csrf'] ?? '', $_SESSION['csrf'])) {
        $utils->redirect($utils->siteUrl('/admin/files/view.php?msg=csrf'));
    }

    $handler = new Uploady\Handler\UploadHandler($db);
    $blocked_files = new Uploady\BlockedFiles($db, $utils);
    $log = new Uploady\ActivityLog($db);

    // A button of a row only changes this row, even if other ones are selected
    $unblock = is_string($_POST['unblock'] ?? null);
    $selected = $unblock ? [$_POST['unblock']] : (is_string($_POST['block'] ?? null) && $_POST['block'] !== ''
        ? [$_POST['block']]
        : array_filter((array) ($_POST['fileid'] ?? []), 'is_string'));

    foreach ($selected as $id) {
        $file = $handler->getFile($id);

        if ($file && $unblock) {
            $blocked_files->unblock($file);
            $log->addForFile('file_unblocked', $data, $file);
        } elseif ($file) {
            $blocked_files->block($file);
            $log->addForFile('file_blocked', $data, $file);
        }
    }

    if (!$unblock) {
        (new Uploady\Reports($db))->closeBlocked($handler, $data->username);
    }

    $utils->redirect($utils->siteUrl('/admin/files/view.php?msg=' . ($unblock ? 'file_unblocked' : 'file_blocked')));
}
