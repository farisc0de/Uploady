<?php
include_once '../session.php';
include_once 'logic/requestsLogic.php';

use Uploady\Form;

$row = isset($_GET['id']) ? $requests->get($_GET['id'], (int) $data->id) : null;

if (isset($_GET['id']) && !$row) {
    $utils->redirect($utils->siteUrl('/profile/requests.php'));
}

// What was entered is still there after an error
$draft = $_SESSION['request_draft'] ?? [];
unset($_SESSION['request_draft']);
$value = fn($key, $saved) => is_string($draft[$key] ?? null) ? $draft[$key] : $saved;

$title = $lang['general'][$row ? 'edit_request' : 'new_request'];
$band = ['title' => $title, 'back' => ['/profile/requests.php', $lang['general']['requests']]];

include_once APP_PATH . 'components/header.php';
?>

<div class="sections sections-narrow">
    <?php if ($message) : ?>
        <?= $utils->alert($message, $color, 'x-circle') ?>
    <?php endif; ?>

    <form class="panel" method="post" action="<?= $utils->siteUrl('/profile/actions/request.php') ?>">
        <?= $utils->input('csrf', $_SESSION['csrf']); ?>
        <?php if ($row) : ?>
            <input type="hidden" name="id" value="<?= $row->id ?>">
        <?php endif; ?>

        <div class="panel-body">
            <?= Form::input('title', $lang['general']['request_title'], $value('title', $row->title ?? ''), ['required' => true, 'maxlength' => 100, 'dir' => 'auto', 'placeholder' => $lang['general']['request_title_example']]) ?>
            <?= Form::textarea('message', $lang['general']['request_message'], $value('message', $row->message ?? ''), ['maxlength' => 2000, 'rows' => 4, 'dir' => 'auto'], $lang['general']['request_message_help']) ?>
            <div class="field-row">
                <?= Form::input('until', $lang['general']['request_until'], $value('until', $row ? ($row->expires_at ? date('Y-m-d', (int) $row->expires_at) : '') : date('Y-m-d', strtotime('+30 days'))), ['type' => 'date', 'min' => date('Y-m-d')], $lang['general']['request_optional']) ?>
                <?= Form::input('max_files', $lang['general']['request_max_files'], $value('max_files', $row ? ($row->max_files ?: '') : '50'), ['type' => 'number', 'min' => 1, 'max' => 99999], $lang['general']['request_optional']) ?>
            </div>
            <?= Form::password('password', $lang['general']['password'], $password_texts, ['autocomplete' => 'new-password', 'minlength' => 6, 'maxlength' => 72], '', $lang['general'][$row && $row->password !== null ? 'keep_empty_msg' : 'request_password_help']) ?>
            <?php if ($row && $row->password !== null) : ?>
                <?= Form::switch('remove_password', $lang['general']['request_remove_password']) ?>
            <?php endif; ?>
        </div>

        <div class="panel-foot">
            <a class="btn btn-default" href="<?= $utils->siteUrl('/profile/requests.php') ?>"><?= $lang['admin']['cancel'] ?></a>
            <button class="btn btn-primary" type="submit"><?= $lang['admin']['save'] ?></button>
        </div>
    </form>
</div>

<?php include_once APP_PATH . 'components/footer.php'; ?>
