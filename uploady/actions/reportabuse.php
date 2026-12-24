<?php

include_once '../session.php';

use Uploady\Mailer;

$tpl = new Uploady\Template(APP_PATH . 'template/emails/');

$handler = new Uploady\Handler\UploadHandler($db);

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $fileId = $utils->sanitize($_POST['fileid'] ?? '');

    if (!$auth->checkToken($_POST['csrf'] ?? '', $_SESSION['csrf'] ?? '')) {
        $utils->redirect($utils->siteUrl("/reportabuse.php?msg=csrf&file_id=" . urlencode($fileId)));
    }

    if (!$handler->fileExist($fileId)) {
        $utils->redirect(SITE_URL . "/reportabuse.php?msg=file_not_found&file_id=" . urlencode($fileId));
    }

    $reporterEmail = filter_var($_POST['emailaddress'] ?? '', FILTER_VALIDATE_EMAIL);

    if ($reporterEmail === false) {
        $utils->redirect(SITE_URL . "/reportabuse.php?msg=invalid_email&file_id=" . urlencode($fileId));
    }

    $mailer = new Mailer($db);

    $sent = $mailer->sendMessage(
        $st["owner_email"],
        "Action Required: Report Abuse - " . $fileId,
        $tpl->loadTemplate(
            'report_abuse',
            [
                'reporter' => htmlspecialchars($reporterEmail, ENT_QUOTES, 'UTF-8'),
                'reported_url' => $fileId,
                'reason' => htmlspecialchars($_POST['fileabusenote'] ?? '', ENT_QUOTES, 'UTF-8'),
                'type' => htmlspecialchars($_POST['abusetype'] ?? '', ENT_QUOTES, 'UTF-8')
            ]
        )
    );

    $utils->redirect(SITE_URL . "/reportabuse.php?msg=" . ($sent ? "report_sent" : "report_failed") . "&file_id=" . urlencode($fileId));
}
