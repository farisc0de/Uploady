<?php
include_once '../../session.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $utils->redirect($utils->siteUrl('/profile/account.php'));
}

if (!$auth->checkToken($_POST['csrf'] ?? '', $_SESSION['csrf'] ?? '')) {
    $utils->redirect($utils->siteUrl('/profile/account.php?msg=csrf'));
}

$is_ended = $user->endOtherSessions((int) $data->id);

if ($is_ended) {
    (new Uploady\ActivityLog($db))->add('account_sessions_ended', $data);
}

$utils->redirect($utils->siteUrl('/profile/account.php?msg=' . ($is_ended ? 'sessions_ended' : 'error')));
