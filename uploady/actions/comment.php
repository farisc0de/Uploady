<?php

include_once '../session.php';

$handler = new Uploady\Handler\UploadHandler($db);
$access = new Uploady\FileAccess($db, $handler, $utils);
$comments = new Uploady\Comments($db);

$file = is_string($_POST['file_id'] ?? null) ? $handler->getFile($_POST['file_id']) : null;

if (!$data || !$file) {
    $utils->redirect($utils->siteUrl($data ? '/index.php' : '/login.php'));
}

$go_back = fn($msg) => $utils->redirect(
    $utils->siteUrl('/download.php?file_id=' . urlencode($file->file_id) . "&msg={$msg}#comments")
);
$can_manage = $access->canManage($file, $user);

if (!$auth->checkToken($_POST['csrf'] ?? '', $_SESSION['csrf'] ?? '')) {
    $go_back('csrf_error');
}

// The page of the file shows why it can't be opened
if (!$can_manage && (!$access->isAvailable($file) || $access->isLocked($file))) {
    $go_back('');
}

if (isset($_POST['delete'])) {
    $comment = $comments->get((int) $_POST['delete']);
    $is_author = $comment && $comment->user_id == $data->id;

    if (!$comment || $comment->file_id !== $file->file_id || (!$is_author && !$can_manage)) {
        $go_back('');
    }

    $comments->delete((int) $comment->id);

    if (!$is_author) {
        (new Uploady\ActivityLog($db))->add('comment_deleted', $data, json_decode($file->file_data)->filename);
    }

    $go_back('comment_deleted');
}

$go_back(Uploady\Comments::isEnabled($file, $st) ? $comments->add($file, $data, $_POST['text'] ?? '') : '');
