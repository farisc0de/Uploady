<?php

$handler = new Uploady\Handler\UploadHandler($db);
$size_limit = $role->get($_SESSION['user_role'])->size_limit ?? MAX_SIZE;
$max_size = Uploady\FileTypes::maxSizeText($size_limit, $is_database_ready);

$formats = array_fill_keys(['image', 'video', 'audio', 'document', 'archive', 'other'], []);

foreach (Uploady\FileTypes::extensions() as $extension) {
    $formats[$handler->getType("file.{$extension}")][] = $extension;
}

$formats = array_filter($formats);
array_walk($formats, fn(&$extensions) => sort($extensions));

$page = 'supported';
$title = $lang["general"]['supported_formats'];
