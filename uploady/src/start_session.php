<?php

$is_https = ($_SERVER['HTTPS'] ?? 'off') !== 'off' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';

// Scripts can't read the cookie, and other websites can't send it with a form
session_start([
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax',
    'cookie_secure' => $is_https,
]);

// This id was replaced. Requests that were already on their way can still use it for a short time
if (isset($_SESSION['replaced_at']) && $_SESSION['replaced_at'] < time() - 300) {
    $_SESSION = [];
    session_regenerate_id(true);
}
