<?php

include_once '../../session.php';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!$auth->checkToken($_POST['csrf'] ?? '', $_SESSION['csrf'])) {
        $utils->redirect($utils->siteUrl('/admin/files/blocked.php?msg=csrf'));
    }

    if (is_string($_POST['hash'] ?? null) && preg_match('/^[0-9a-f]{64}$/', $_POST['hash'])) {
        $blocked_files = new Uploady\BlockedFiles($db, $utils);
        $names = array_column($blocked_files->getAll(), 'filename', 'hash');

        if (isset($names[$_POST['hash']])) {
            $blocked_files->unblockHash($_POST['hash']);
            (new Uploady\ActivityLog($db))->add('file_unblocked', $data, $names[$_POST['hash']]);
        }

        $utils->redirect($utils->siteUrl('/admin/files/blocked.php?msg=file_unblocked'));
    }

    $utils->redirect($utils->siteUrl('/admin/files/blocked.php?msg=error'));
}
