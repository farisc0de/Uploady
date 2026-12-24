<?php
require_once '../../session.php';

header("Content-type: application/json; charset=UTF-8");

if ($_SERVER['REQUEST_METHOD'] != "POST" || !$auth->checkToken($_POST['csrf'] ?? '', $_SESSION['csrf'] ?? '')) {
    http_response_code(403);
    echo json_encode(["sent" => false, "message" => "CSRF token is invalid."]);
    exit;
}

$mailer = new Uploady\Mailer($db);

$sent = $mailer->sendMessage(
    $st['owner_email'],
    "Uploady test email",
    "<p>This is a test email from {$st['website_name']}. Your email settings are working.</p>"
);

echo json_encode([
    "sent" => $sent,
    "message" => $sent
        ? "The test email was sent to {$st['owner_email']}. Check the inbox and the spam folder."
        : "The test email was not sent. {$mailer->getError()}"
], JSON_INVALID_UTF8_SUBSTITUTE);
