<?php
include_once '../session.php';
include_once 'logic/editLogic.php';

use Uploady\Form;

$is_own = $user_data->id == $data->id;
[$status, $color] = $user->getStatus($user_data);

$page_title = $utils->html($user_data->username);
$page_text = '<span class="tag ' . $color . '">' . $lang['admin']["status_{$status}"] . '</span>';
$page_parent = ['/admin/users/view.php', $lang['admin']['users']];
$page_actions = '<div class="d-flex flex-wrap gap-2"><a class="btn btn-default" href="' . $utils->siteUrl("/admin/files/view.php?user={$user_data->id}") . '">'
    . '<i class="bi bi-folder2 me-2" aria-hidden="true"></i>' . $lang['admin']['show_files'] . '</a>'
    . '<a class="btn btn-default" href="' . $utils->siteUrl("/admin/activity/view.php?user={$user_data->id}") . '">'
    . '<i class="bi bi-clock-history me-2" aria-hidden="true"></i>' . $lang['admin']['show_activity'] . '</a></div>';

include_once '../components/layout-header.php';
include_once APP_PATH . 'components/table-tools.php';
?>

<div class="form-panel mb-3">
    <?php $storage = (new Uploady\Storage($db, $utils))->getSummary($user_data->user_id, $lang); ?>
    <?php include_once APP_PATH . 'components/storage-meter.php'; ?>
</div>

<form class="panel form-panel" method="post" action="<?= $utils->siteUrl('/admin/users/actions/update.php') ?>">
    <?= $utils->input('csrf', $_SESSION['csrf']); ?>
    <input type="hidden" name="id" value="<?= $user_data->id ?>">

    <div class="panel-body">
        <?= Form::input('username', $lang['admin']['username'], $user_data->username, ['required' => true, 'maxlength' => 25, 'pattern' => '[^@]+', 'autocomplete' => 'off'], $lang['admin']['username_help']) ?>
        <?= Form::input('email', $lang['admin']['email'], $user_data->email, ['type' => 'email', 'required' => true, 'autocomplete' => 'off']) ?>
        <?= Form::input('password', $lang['admin']['new_password'], '', ['type' => 'password', 'autocomplete' => 'new-password'], $lang['admin']['new_password_help']) ?>

        <?php if ($is_own) : ?>
            <?= Form::input('current_password', $lang['general']['current_password'], '', ['type' => 'password', 'autocomplete' => 'current-password'], $lang['general']['current_password_help']) ?>
            <p class="text-secondary mb-0"><?= $lang['admin']['own_account_note'] ?></p>
        <?php else : ?>
            <?= Form::select('role', $lang['admin']['role'], array_column($roles, 'title', 'id'), $user_data->role) ?>
            <?= Form::switch('is_active', $lang['admin']['is_active'], $user_data->is_active, $lang['admin']['is_active_help']) ?>
        <?php endif; ?>
    </div>

    <div class="panel-foot">
        <a class="btn btn-default" href="view.php"><?= $lang['admin']['cancel'] ?></a>
        <button class="btn btn-primary" type="submit"><?= $lang['admin']['save'] ?></button>
    </div>
</form>

<?php if (!$is_own) : ?>
    <form class="panel form-panel mt-4" method="post" action="<?= $utils->siteUrl('/admin/users/actions/delete.php') ?>">
        <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
        <input type="hidden" name="userid[]" value="<?= $user_data->id ?>">

        <div class="panel-bar justify-content-between">
            <div>
                <h2 class="h6 mb-1"><?= $lang['admin']['delete_user'] ?></h2>
                <span class="text-secondary"><?= $lang['admin']['delete_user_text'] ?></span>
            </div>
            <button class="btn btn-outline-danger" type="button" data-bs-toggle="modal" data-bs-target="#delete-dialog"><?= $lang['admin']['delete_user'] ?></button>
        </div>

        <?= $delete_dialog($lang['admin']['delete_this_user'], $lang['admin']['delete_user_text']) ?>
    </form>
<?php endif; ?>

<?php include_once '../components/layout-footer.php'; ?>
