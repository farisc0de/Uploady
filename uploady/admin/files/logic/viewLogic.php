<?php

$upload = new \Uploady\Handler\UploadHandler($db);

$text = fn($key) => is_string($_GET[$key] ?? null) ? trim($_GET[$key]) : '';

// The charts of the dashboard have links with these filters
$day = function ($key) use ($text) {
    $date = DateTime::createFromFormat('!Y-m-d', $text($key));

    return $date && $date->format('Y-m-d') === $text($key) ? $text($key) : '';
};
$country_name = $upload->getCountries()[$text('country')] ?? null;

$per_page = 25;
$owner = $text('user') === '' ? null : $user->get((int) $text('user'));
$filters = [
    'search' => $text('search'),
    'type' => $text('type'),
    'tag' => \Uploady\Tags::parse($text('tag'))[0] ?? '',
    'user_id' => $owner->user_id ?? '',
    'status' => $text('status'),
    'country' => $country_name === null ? '' : $text('country'),
    'from' => $day('from'),
    'to' => $day('to'),
    'sort' => $text('sort') ?: 'uploaded',
    // The latest files are first if nothing is selected
    'order' => ($text('order') ?: ($text('sort') === '' ? 'desc' : 'asc')) === 'desc' ? 'desc' : 'asc',
];

$total = $upload->countFiltered($filters);
$page_number = min(max(1, (int) $text('page')), max(1, (int) ceil($total / $per_page)));
$files = $upload->getFiltered($filters, $per_page, ($page_number - 1) * $per_page);
$comment_counts = (new \Uploady\Comments($db))->count($files);
$has_filters = $filters['search'] !== '' || $filters['type'] !== '' || $filters['tag'] !== '' || $filters['status'] !== '' || $owner
    || $filters['country'] !== '' || $filters['from'] !== '' || $filters['to'] !== '';
