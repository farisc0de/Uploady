<?php

include_once '../../session.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!$auth->checkToken($_POST['csrf'] ?? '', $_SESSION['csrf'])) {
        $utils->redirect($utils->siteUrl('/admin/reports/view.php?msg=csrf'));
    }

    $reports = new Uploady\Reports($db);
    $log = new Uploady\ActivityLog($db);

    // The list of closed reports
    if (isset($_POST['reopen'])) {
        $report = $reports->get((int) $_POST['reopen']);

        if ($report && $report->result === 'dismissed') {
            $reports->reopen((int) $report->id);
            $log->add('report_reopened', $data, $report->filename);
        }

        $utils->redirect($utils->siteUrl('/admin/reports/view.php?msg=report_reopened'));
    }

    if (isset($_POST['reportid'])) {
        foreach ((array) $_POST['reportid'] as $id) {
            $report = $reports->get((int) $id);

            if ($report && $report->closed_at) {
                $reports->delete((int) $report->id);
                $log->add('report_deleted', $data, $report->filename);
            }
        }

        $utils->redirect($utils->siteUrl('/admin/reports/view.php?status=closed&msg=report_deleted'));
    }

    // The list of open reports
    $file_id = is_string($_POST['file_id'] ?? null) ? $_POST['file_id'] : '';
    $handler = new Uploady\Handler\UploadHandler($db);
    $file = $handler->getFile($file_id);
    $action = $_POST['action'] ?? '';
    $msg = 'error';

    if ($action === 'dismiss') {
        $report = $reports->getOpenByFile($file_id);
        $reports->close($file_id, 'dismissed', $data->username);

        if ($report) {
            $log->add('report_dismissed', $data, $report->filename);
        }

        $msg = 'report_dismissed';
    } elseif ($action === 'block' && $file) {
        (new Uploady\BlockedFiles($db, $utils))->block($file);
        $reports->closeBlocked($handler, $data->username);
        $log->addForFile('file_blocked', $data, $file);
        $msg = 'file_blocked';
    } elseif ($action === 'delete' && $file) {
        $handler->deleteFileAsAdmin($file_id);
        $utils->deleteUploadedFile($file->user_id, json_decode($file->file_data));
        $reports->close($file_id, 'deleted', $data->username);
        $log->addForFile('file_deleted', $data, $file);
        $msg = 'reported_file_deleted';
    }

    $utils->redirect($utils->siteUrl("/admin/reports/view.php?msg={$msg}"));
}
