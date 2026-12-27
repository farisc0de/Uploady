<?php

/**
 * List uploaded files that are on disk but have no record in the database
 *
 * Before the file deletion fix, deleting a file removed its record but left the
 * file on disk, still reachable by its direct link. This script only lists those
 * files and never deletes anything.
 *
 * Usage: php bin/list-orphaned-files.php > orphaned-files.txt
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

$root = realpath(APP_PATH . UPLOAD_FOLDER);

if ($root === false) {
    fail("The upload folder was not found: " . APP_PATH . UPLOAD_FOLDER);
}

// The disk is read before the database, so a file uploaded while the script is
// running is not reported.
$on_disk = [];

foreach (new FilesystemIterator($root) as $folder) {
    // The settings folder holds the website logo and favicon, and the partial folder
    // holds running uploads.
    if (!$folder->isDir() || in_array($folder->getFilename(), ['settings', Uploady\PartialUploads::FOLDER], true)) {
        continue;
    }

    foreach (new FilesystemIterator($folder->getPathname()) as $file) {
        if ($file->isFile() && !in_array($file->getFilename(), ['.htaccess', 'index.html'])) {
            $on_disk["{$folder->getFilename()}/{$file->getFilename()}"] = [$file->getMTime(), $file->getSize()];
        }
    }
}

$db->prepare("SELECT file_id, user_id, file_data FROM files");
$db->execute();

$records = $db->resultset();

if (!$records && $on_disk) {
    fail("The database has no files, but the upload folder has " . count($on_disk) .
        ". Check that Uploady is using the right database. If it is, all of them are left over.");
}

$orphans = $on_disk;

foreach ($records as $record) {
    $data = json_decode($record->file_data);

    if (!is_object($data)) {
        fail("The record of file {$record->file_id} can't be read, so its file would be listed by mistake.");
    }

    unset($orphans["{$record->user_id}/{$utils->getStoredFilename($data)}"]);
}

ksort($orphans);

$utility = new \Farisc0de\PhpFileUploading\Utility();

foreach ($orphans as $path => [$modified, $size]) {
    // Original filenames can contain control characters
    $path = preg_replace('/[\x00-\x1F\x7F]/', '?', $path);

    echo date('Y-m-d', $modified), "\t", $utility->formatBytes($size), "\t", $path, PHP_EOL;
}

fwrite(STDERR, sprintf(
    "%d of %d files in %s have no database record (%s)." . PHP_EOL,
    count($orphans),
    count($on_disk),
    $root,
    $utility->formatBytes(array_sum(array_column($orphans, 1)))
));
