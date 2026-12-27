<?php

/**
 * Upload a file in several parts
 *
 * step=start   name, size, resume (an earlier id)   -> id, offset
 * step=send    id, offset, part                     -> offset
 * step=finish  id                                   -> the file, or 202 if it is still checked
 * step=cancel  id
 *
 * 404: the upload does not exist any more, 409: the part does not fit at this offset,
 * 413: the part is too large for the server, 500: try again
 */

include_once '../session.php';

header("Content-type: application/json; charset=UTF-8");
header("Cache-Control: no-store");

// The parts of several files arrive at the same time, so they must not wait for each other
session_write_close();

$respond = function (int $status, array $data): never {
    http_response_code($status);
    echo json_encode($data);
    exit;
};

$uploads = new Uploady\PartialUploads($db, $utils);
$owner = $_SESSION['user_id'];
$step = $_POST['step'] ?? '';

if (Uploady\FileTypes::isRequestTooLarge() || ($_FILES['part']['error'] ?? null) === UPLOAD_ERR_INI_SIZE) {
    $respond(413, ['error' => $lang['general']['file_is_too_large']]);
}

try {
    if ($step === 'start') {
        $upload = $uploads->get($_POST['resume'] ?? null, $owner);
        $name = Uploady\FileTypes::cleanFilename(is_string($_POST['name'] ?? null) ? $_POST['name'] : '');
        $size = is_string($_POST['size'] ?? null) && preg_match('/^\d{1,15}$/D', $_POST['size']) ? (int) $_POST['size'] : 0;

        if ($upload && (int) $upload->size === $size && $upload->filename === $name && $upload->file_id === null) {
            $respond(200, ['id' => $upload->id, 'offset' => $uploads->getOffset($upload)]);
        }

        // The whole file is checked again at the end, but nobody should wait for it
        $error = match (true) {
            $size === 0 => 'file_is_empty',
            mb_strlen($name) > 255 || !in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), Uploady\FileTypes::extensions(), true) => 'file_type_is_not_allowed',
            $size > Uploady\Storage::toBytes($role->get($_SESSION['user_role'])->size_limit ?? MAX_SIZE) => 'file_is_too_large',
            default => null,
        };

        if ($error) {
            $respond(400, ['error' => $lang['general'][$error]]);
        }

        $id = $uploads->start($owner, $name, $size);

        if ($id === null) {
            $respond(400, ['error' => (new Uploady\Storage($db, $utils))->getError($owner, $lang)]);
        }

        $respond(200, ['id' => $id, 'offset' => 0]);
    }

    $upload = $uploads->get($_POST['id'] ?? null, $owner);

    if (!$upload) {
        $respond(404, ['error' => $lang['general']['upload_failed']]);
    }

    if ($step === 'send') {
        $is_added = ($_FILES['part']['error'] ?? null) === UPLOAD_ERR_OK
            && $uploads->append($upload, (int) ($_POST['offset'] ?? -1), $_FILES['part']['tmp_name']);

        $respond($is_added ? 200 : 409, ['offset' => $uploads->getOffset($upload)]);
    }

    if ($step === 'finish') {
        if ($uploads->getOffset($upload) !== (int) $upload->size) {
            $respond(409, ['offset' => $uploads->getOffset($upload)]);
        }

        // The work goes on if the browser or the server does not wait any longer
        ignore_user_abort(true);
        set_time_limit(0);

        $uploader = new Uploady\Uploader($db, $utils, $role, $st, $lang);
        $file_id = $uploads->finish($upload, fn($file) => $uploader->save($file, $owner, (int) $_SESSION['user_role']));

        if ($file_id === null) {
            $respond(202, ['status' => 'checking']);
        }

        $response = $uploader->getResponse($file_id, isset($_SESSION['loggedin']));

        $respond($response ? 200 : 404, $response ?? ['error' => $lang['general']['upload_failed']]);
    }

    if ($step === 'cancel') {
        $uploads->delete($upload->id);
        $respond(200, ['status' => 'canceled']);
    }

    $respond(400, ['error' => $lang['general']['upload_failed']]);
} catch (\Exception $e) {
    // Only the last step has messages for the user
    if ($step === 'finish' && $e instanceof \RuntimeException && !$e instanceof \PDOException) {
        $respond(400, ['error' => $e->getMessage()]);
    }

    error_log("Uploady could not save a file: " . $e->getMessage());
    $respond(500, ['error' => $lang['general']['upload_failed']]);
}
