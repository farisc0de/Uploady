<?php

$handler = new Uploady\Handler\UploadHandler($db);
$access = new Uploady\FileAccess($db, $handler, $utils);

$file = is_string($_GET['file_id'] ?? null) ? $handler->getFile($_GET['file_id']) : null;
$can_manage = $file && $access->canManage($file, $user);

// The owner should know why the file is gone
$is_own_blocked = $file && $access->isBlocked($file) && !$can_manage && $file->user_id === $_SESSION['user_id'];

// The owner can still open the page if the download limit is reached
if ($file && !$access->isAvailable($file) && !($can_manage && $handler->fileExist($file->file_id))) {
    $file = null;
}

$page = 'download_file';
$title = $lang["general"][$is_own_blocked ? 'file_blocked' : 'file_not_available'];
$is_locked = $file && !$can_manage && $access->isLocked($file);

if ($is_locked) {
    // Nothing about the file is shown before the password is entered
    $title = $lang["general"]['file_locked'];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!$auth->checkToken($_POST['csrf'] ?? '', $_SESSION['csrf'] ?? '')) {
            $error = $lang["general"]['csrf_error'];
        } else {
            $is_open = $access->unlock(
                $file,
                is_string($_POST['password'] ?? null) ? $_POST['password'] : '',
                (new Uploady\DataCollection())->collectIP()
            );

            if ($is_open) {
                $utils->redirect($utils->siteUrl('/download.php?file_id=' . urlencode($file->file_id)));
            }

            $error = $lang["general"][$is_open === null ? 'too_many_passwords' : 'wrong_password'];
        }
    }
} elseif ($file) {
    $file_data = json_decode($file->file_data);
    $title = $file_data->filename;
    $downloads = (int) $file->downloads;
    $is_owner = $file->user_id === $_SESSION['user_id'];

    // Everybody could save the file from its preview without counting a download
    $has_preview = $can_manage || $access->maxDownloads($file) === 0;
    $type = $file_data->filetype ?? $file_data->filemime ?? '';

    $preview = match (true) {
        !$has_preview => null,
        in_array($type, ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/bmp', 'image/avif'], true) => 'image',
        in_array($type, ['video/mp4', 'video/webm', 'video/ogg'], true) => 'video',
        in_array($type, ['audio/mpeg', 'audio/mp4', 'audio/x-m4a', 'audio/ogg', 'audio/wav', 'audio/x-wav', 'audio/flac'], true) => 'audio',
        $type === 'application/pdf' => 'pdf',
        default => null,
    };

    $short_link = (new Uploady\ShortLinks($db, $utils))->getLink($file);

    // The code is created here, so no other website learns the link
    $qr_provider = new \RobThree\Auth\Providers\Qr\BaconQrCodeProvider(format: 'svg');
    $qr_code = 'data:image/svg+xml;base64,' . base64_encode(
        $qr_provider->getQRCodeImage($short_link, 200)
    );

    $extension = strtoupper(pathinfo($file_data->filename, PATHINFO_EXTENSION));

    $details = array_filter([
        $lang["admin"]['uploaded'] => date('Y-m-d', strtotime($file->uploaded_at)),
        $lang["general"]['download_count'] => $downloads . ($access->maxDownloads($file) ? " / {$access->maxDownloads($file)}" : ''),
        $lang["general"]['expires'] => $access->expiryDate($file),
    ], fn($value) => $value !== '' && $value !== null);
} else {
    http_response_code(404);
}
