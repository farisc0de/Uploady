<?php

$text = fn($key) => is_string($_GET[$key] ?? null) ? trim($_GET[$key]) : '';

$per_page = 25;
$filters = [
    'search' => $text('search'),
    'role' => (int) $text('role'),
    'status' => $text('status'),
    'sort' => $text('sort') ?: 'username',
    'order' => $text('order') === 'desc' ? 'desc' : 'asc',
];

$total = $user->countFiltered($filters);

// The page can be too high after a filter is changed or users are deleted
$page_number = min(max(1, (int) $text('page')), max(1, (int) ceil($total / $per_page)));

$users = $user->getFiltered($filters, $per_page, ($page_number - 1) * $per_page);
$roles = $role->getAll();
$has_filters = $filters['search'] !== '' || $filters['role'] || $filters['status'] !== '';
