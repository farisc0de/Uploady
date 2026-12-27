<?php

/**
 * Delete all expired files
 *
 * Uploady also does this about once an hour while people visit the website. Use this
 * script in a scheduled task if files must be deleted on time without visitors.
 *
 * Usage: php bin/delete-expired-files.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

function fail(string $message): never
{
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

// The config expects a web request. During the installation it redirects all URLs
// that do not contain install.php.
$_SERVER['HTTP_HOST'] = 'cli';
$_SERVER['REQUEST_URI'] = '/install.php';

try {
    require_once dirname(__DIR__) . '/config/config.php';
} catch (\Throwable $th) {
    fail(isset($db) && !$db->isConnected()
        ? "Could not connect to the database. Check the database settings."
        : "Could not load Uploady: {$th->getMessage()}");
}

if (ENVIRONMENT == 'installation') {
    fail("Uploady is not installed yet.");
}

if (!$is_database_ready) {
    fail("The database is not up to date. Open the admin panel to see what is missing.");
}

// Without it, only the records would be deleted and the files would stay
if (!is_dir(APP_PATH . UPLOAD_FOLDER) || !is_writable(APP_PATH . UPLOAD_FOLDER)) {
    fail("The upload folder can't be changed by this user: " . APP_PATH . UPLOAD_FOLDER);
}

// The command line can have another timezone, and files would be deleted too early
if (empty($st['php_timezone']) || !@date_default_timezone_set($st['php_timezone'])) {
    fail("The timezone of the website is not known yet. Open the website once and try again.");
}

try {
    $count = (new Uploady\Cleanup($db, $utils))->run();
} catch (\Throwable $th) {
    fail("Could not delete the expired files: {$th->getMessage()}");
}

echo "Deleted expired files: {$count}", PHP_EOL;
