<?php

$upload = new \Uploady\Handler\UploadHandler($db);
$short_links = new \Uploady\ShortLinks($db, $utils);
$access = new \Uploady\FileAccess($db, $upload, $utils);

$storage_space = new \Uploady\Storage($db, $utils);
$storage_space->deleteExpired($_SESSION['user_id']);
$storage = $storage_space->getSummary($_SESSION['user_id'], $lang);

$text = fn($key) => is_string($_GET[$key] ?? null) ? trim($_GET[$key]) : '';

// The files that arrived with a link
$requests = Uploady\UploadRequests::isEnabled($st) ? array_column((new Uploady\UploadRequests($db, $utils))->getAll((int) $data->id), null, 'id') : [];
$current_request = $requests[(int) $text('request')] ?? null;

$per_page = 25;
$filters = [
    'search' => $text('search'),
    'type' => $text('type'),
    'tag' => \Uploady\Tags::parse($text('tag'))[0] ?? '',
    'request' => $current_request->id ?? '',
    'user_id' => $_SESSION['user_id'],
    'sort' => $text('sort') ?: 'uploaded',
    // The latest files are first if nothing is selected
    'order' => ($text('order') ?: ($text('sort') === '' ? 'desc' : 'asc')) === 'desc' ? 'desc' : 'asc',
];

$total = $upload->countFiltered($filters);
$page_number = min(max(1, (int) $text('page')), max(1, (int) ceil($total / $per_page)));
$files = $upload->getFiltered($filters, $per_page, ($page_number - 1) * $per_page);
$comment_counts = (new \Uploady\Comments($db))->count($files);
$all_tags = (new \Uploady\Tags($db))->getAll($_SESSION['user_id']);
$has_filters = $filters['search'] !== '' || $filters['type'] !== '' || $filters['tag'] !== '' || $current_request;

$page = 'myFiles';
$title = $lang["general"]['my_files_title'];
