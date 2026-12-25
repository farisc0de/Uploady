<?php

include_once '../../session.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!$auth->checkToken($_POST['csrf'] ?? '', $_SESSION['csrf'])) {
        $utils->redirect($utils->siteUrl('/admin/reports/view.php?msg=csrf'));
    }

    $reports = new Uploady\Reports($db);

    // The list of closed reports
    if (isset($_POST['reopen'])) {
        $reports->reopen((int) $_POST['reopen']);
        $utils->redirect($utils->siteUrl('/admin/reports/view.php?msg=report_reopened'));
    }

    if (isset($_POST['reportid'])) {
        array_map(fn($id) => $reports->delete((int) $id), (array) $_POST['reportid']);
        $utils->redirect($utils->siteUrl('/admin/reports/view.php?status=closed&msg=report_deleted'));
    }

    // The list of open reports
    $file_id = is_string($_POST['file_id'] ?? null) ? $_POST['file_id'] : '';
    $handler = new Uploady\Handler\UploadHandler($db);
    $file = $handler->getFile($file_id);
    $action = $_POST['action'] ?? '';
    $msg = 'error';

    if ($action === 'dismiss') {
        $reports->close($file_id, 'dismissed', $data->username);
        $msg = 'report_dismissed';
    } elseif ($action === 'block' && $file) {
        (new Uploady\BlockedFiles($db, $utils))->block($file);
        $reports->closeBlocked($handler, $data->username);
        $msg = 'file_blocked';
    } elseif ($action === 'delete' && $file) {
        $handler->deleteFileAsAdmin($file_id);
        $utils->deleteUploadedFile($file->user_id, json_decode($file->file_data));
        $reports->close($file_id, 'deleted', $data->username);
        $msg = 'reported_file_deleted';
    }

    $utils->redirect($utils->siteUrl("/admin/reports/view.php?msg={$msg}"));
}
