<?php

require_once '../../session.php';

header("Content-type: application/json; charset=UTF-8");

$mailer = new Uploady\Mailer($db);

$sent = $mailer->sendMessage(
    $st['owner_email'],
    "Uploady test email",
    "<p>This is a test email from {$st['website_name']}. Your email settings are working.</p>"
);

echo json_encode([
    "sent" => $sent,
    "message" => $sent
        ? "{$lang['admin']['test_email_sent']} ({$st['owner_email']})"
        : "{$lang['admin']['test_email_failed']} {$mailer->getError()}"
], JSON_INVALID_UTF8_SUBSTITUTE);
