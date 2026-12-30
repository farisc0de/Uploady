<?php

include_once '../../session.php';

if (!Uploady\UploadRequests::isEnabled($st)) {
    $utils->redirect($utils->siteUrl('/profile/my_files.php'));
}

$requests = new Uploady\UploadRequests($db, $utils);
$account_id = (int) $data->id;
$show = fn($message, $page = 'requests.php') => $utils->redirect($utils->siteUrl("/profile/{$page}" . (str_contains($page, '?') ? '&' : '?') . "msg={$message}"));

// The buttons of the list
foreach (['open', 'close', 'delete'] as $button) {
    if (!isset($_POST[$button])) {
        continue;
    }

    $request = $requests->get($_POST[$button], $account_id);

    if ($request) {
        $button === 'delete' ? $requests->delete($request) : $requests->setOpen($request, $button === 'open');
    }

    $show($button === 'delete' ? 'request_deleted' : 'request_saved');
}

$request = isset($_POST['id']) ? $requests->get($_POST['id'], $account_id) : null;

if (isset($_POST['id']) && !$request) {
    $utils->redirect($utils->siteUrl('/profile/requests.php'));
}

$form = 'request.php' . ($request ? "?id={$request->id}" : '');
$password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
$values = Uploady\UploadRequests::parse($_POST);

$error = match (true) {
    $values === null => 'request_invalid',
    // Longer passwords would be cut off
    $password !== '' && (strlen($password) < 6 || strlen($password) > 72) => 'password_length',
    !$request && !(new Uploady\RateLimiter($db))->allow('request_create', (string) $account_id, 30) => 'request_too_many',
    default => null,
};

if ($error) {
    $_SESSION['request_draft'] = array_intersect_key($_POST, array_flip(['title', 'message', 'until', 'max_files']));
    $show($error, $form);
}

$requests->save($account_id, $values, match (true) {
    !empty($_POST['remove_password']) => '',
    $password !== '' => $password,
    default => null,
}, $request ? (int) $request->id : null);

$show('request_saved');
