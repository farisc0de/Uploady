<?php

$handler = new Uploady\Handler\UploadHandler($db);
$short_links = new Uploady\ShortLinks($db, $utils);

// The server uses the limit of the role too. Guests have their own role
$size_limit = $role->get($_SESSION['user_role'])->size_limit ?? MAX_SIZE;
$max_days = $role->getMaxDays($_SESSION['user_role']);
$max_size = Uploady\FileTypes::maxSizeText($size_limit, $is_database_ready);
$max_bytes = Uploady\FileTypes::maxSize($size_limit, $is_database_ready);

$storage = isset($_SESSION['loggedin']) ? (new Uploady\Storage($db, $utils))->getSummary($_SESSION['user_id'], $lang) : null;

$recent_files = isset($_SESSION['loggedin']) ? $handler->getFiltered(
    ['search' => '', 'type' => '', 'user_id' => $_SESSION['user_id'], 'sort' => 'uploaded', 'order' => 'desc'],
    5,
    0
) : [];

$page = 'index';
$title = $st['website_headline'];
