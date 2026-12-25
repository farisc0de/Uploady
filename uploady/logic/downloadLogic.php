<?php

$handler = new Uploady\Handler\UploadHandler($db);
$access = new Uploady\FileAccess($db, $handler, $utils);

$file = is_string($_GET['file_id'] ?? null) ? $handler->getFile($_GET['file_id']) : null;
$can_manage = $file && $access->canManage($file, $user);

// The owner can still open the page if the download limit is reached
if ($file && !$access->isAvailable($file) && !($can_manage && $handler->fileExist($file->file_id))) {
    $file = null;
}

$page = 'download_file';
$title = $lang["general"]['file_not_available'];

if ($file) {
    $file_data = json_decode($file->file_data);
    $title = $file_data->filename;
    $downloads = (int) $file->downloads;
    $is_owner = $file->user_id === $_SESSION['user_id'];

    // Everybody could save the file from its preview without counting a download
    $has_preview = $can_manage || $access->maxDownloads($file) === 0;
    $type = $file_data->filetype ?? '';

    $preview = match (true) {
        !$has_preview => null,
        in_array($type, ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/bmp', 'image/avif'], true) => 'image',
        in_array($type, ['video/mp4', 'video/webm', 'video/ogg'], true) => 'video',
        in_array($type, ['audio/mpeg', 'audio/mp4', 'audio/x-m4a', 'audio/ogg', 'audio/wav', 'audio/x-wav', 'audio/flac'], true) => 'audio',
        default => null,
    };

    // The code is created here, so no other website learns the link
    $qr_provider = new \RobThree\Auth\Providers\Qr\BaconQrCodeProvider(format: 'svg');
    $qr_code = 'data:image/svg+xml;base64,' . base64_encode(
        $qr_provider->getQRCodeImage($utils->siteUrl('/download.php?file_id=' . urlencode($file->file_id)), 200)
    );

    $details = array_filter([
        $lang["general"]['file_type'] => $type,
        $lang["general"]['upload_date'] => date('Y-m-d', strtotime($file->uploaded_at)),
        $lang["general"]['download_count'] => $downloads . ($access->maxDownloads($file) ? " / {$access->maxDownloads($file)}" : ''),
        $lang["general"]['expires'] => $access->expiryDate($file),
        'SHA-256' => $file_data->hash ?? '',
    ], fn($value) => $value !== '' && $value !== null);
} else {
    http_response_code(404);
}
