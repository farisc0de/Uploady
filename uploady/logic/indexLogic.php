<?php

// Browsers do not agree on the MIME types of files like ZIP or RAR, so the
// upload page checks the extensions
$allowedExtensions = '.' . implode(',.', Uploady\FileTypes::extensions());

$page = 'index';
$title = $st['website_headline'];
