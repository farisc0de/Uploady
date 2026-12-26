<?php

$upload = new \Uploady\Handler\UploadHandler($db);

$text = fn($key) => is_string($_GET[$key] ?? null) ? trim($_GET[$key]) : '';

$per_page = 25;
$owner = $text('user') === '' ? null : $user->get((int) $text('user'));
$filters = [
    'search' => $text('search'),
    'type' => $text('type'),
    'tag' => \Uploady\Tags::parse($text('tag'))[0] ?? '',
    'user_id' => $owner->user_id ?? '',
    'status' => $text('status'),
    'sort' => $text('sort') ?: 'uploaded',
    // The latest files are first if nothing is selected
    'order' => ($text('order') ?: ($text('sort') === '' ? 'desc' : 'asc')) === 'desc' ? 'desc' : 'asc',
];

$total = $upload->countFiltered($filters);
$page_number = min(max(1, (int) $text('page')), max(1, (int) ceil($total / $per_page)));
$files = $upload->getFiltered($filters, $per_page, ($page_number - 1) * $per_page);
$comment_counts = (new \Uploady\Comments($db))->count($files);
$has_filters = $filters['search'] !== '' || $filters['type'] !== '' || $filters['tag'] !== '' || $filters['status'] !== '' || $owner;
