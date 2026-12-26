<?php
include_once '../../session.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $utils->redirect($utils->siteUrl('/profile/my_files.php'));
}

if (!$auth->checkToken($_POST['csrf'] ?? '', $_SESSION['csrf'] ?? '')) {
    $utils->redirect($utils->siteUrl('/profile/my_files.php?msg=csrf'));
}

$handler = new Uploady\Handler\UploadHandler($db);
$tags = new Uploady\Tags($db);
$selected_tags = Uploady\Tags::parse($_POST['tags'] ?? '');
$ids = array_filter((array) ($_POST['fileid'] ?? []), 'is_string');
$is_complete = true;

if (!$selected_tags || !$ids) {
    $utils->redirect($utils->siteUrl('/profile/my_files.php'));
}

foreach ($ids as $id) {
    $file = $handler->getFile($id);

    if ($file && $file->user_id === $_SESSION['user_id']) {
        $is_saved = isset($_POST['remove']) ? $tags->remove($file, $selected_tags) : $tags->add($file, $selected_tags);
        $is_complete = $is_saved && $is_complete;
    }
}

$utils->redirect($utils->siteUrl('/profile/my_files.php?msg=' . ($is_complete ? 'tags_saved' : 'tags_limit')));
