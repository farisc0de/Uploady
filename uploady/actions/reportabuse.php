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

    // People do not see this field, but bots fill it in
    if (!empty($_POST['website'])) {
        $utils->redirect($utils->siteUrl("/reportabuse.php?msg=report_sent&file_id=" . urlencode($fileId)));
    }

    if (!(new Uploady\Recaptcha($settings, 'report_abuse'))->verify()) {
        $utils->redirect($utils->siteUrl("/reportabuse.php?msg=recaptcha&file_id=" . urlencode($fileId)));
    }

    if (!$handler->fileExist($fileId)) {
        $utils->redirect(SITE_URL . "/reportabuse.php?msg=file_not_found&file_id=" . urlencode($fileId));
    }

    $reporterEmail = filter_var($_POST['emailaddress'] ?? '', FILTER_VALIDATE_EMAIL);

    if ($reporterEmail === false) {
        $utils->redirect(SITE_URL . "/reportabuse.php?msg=invalid_email&file_id=" . urlencode($fileId));
    }

    $limiter = new Uploady\RateLimiter($db);
    $visitor = (new Uploady\DataCollection())->collectIP();

    if (!$limiter->allow('report_visitor', $visitor, 5)) {
        $utils->redirect($utils->siteUrl("/reportabuse.php?msg=too_many&file_id=" . urlencode($fileId)));
    }

    if (!$limiter->allow('report_file', $fileId, 3, 24 * 3600)) {
        $utils->redirect($utils->siteUrl("/reportabuse.php?msg=already_reported&file_id=" . urlencode($fileId)));
    }

    // Bots can use many addresses, so there is also a limit for all visitors
    if (!$limiter->allow('report_all', '', 30)) {
        $utils->redirect($utils->siteUrl("/reportabuse.php?msg=too_many&file_id=" . urlencode($fileId)));
    }

    $reason = is_string($_POST['fileabusenote'] ?? null) ? mb_substr($_POST['fileabusenote'], 0, 5000) : '';
    $type = in_array($_POST['abusetype'] ?? null, ['copyright', 'illegal', 'harmful'], true) ? $_POST['abusetype'] : 'other';

    $is_stored = (new Uploady\Reports($db))->add($handler->getFile($fileId), $reporterEmail, $type, $reason);

    $mailer = new Mailer($db);

    $sent = $mailer->sendMessage(
        $st["owner_email"],
        "Action Required: Report Abuse - " . $fileId,
        $tpl->loadTemplate(
            'report_abuse',
            [
                'reporter' => htmlspecialchars($reporterEmail, ENT_QUOTES, 'UTF-8'),
                'reported_url' => htmlspecialchars($fileId, ENT_QUOTES, 'UTF-8'),
                'admin_url' => $utils->siteUrl('/admin/reports/view.php#file-' . urlencode($fileId)),
                'reason' => htmlspecialchars($reason, ENT_QUOTES, 'UTF-8'),
                'type' => $type
            ]
        )
    );

    $utils->redirect(SITE_URL . "/reportabuse.php?msg=" . ($is_stored || $sent ? "report_sent" : "report_failed") . "&file_id=" . urlencode($fileId));
}
