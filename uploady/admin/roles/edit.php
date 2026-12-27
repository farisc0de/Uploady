<?php
include_once '../session.php';
include_once 'logic/editLogic.php';

use Uploady\Form;

$page_title = $utils->html($role_data->title);
$page_parent = ['/admin/roles/view.php', $lang['admin']['roles']];

include_once '../components/layout-header.php';
?>

<form class="panel form-panel" method="post" action="<?= $utils->siteUrl('/admin/roles/actions/update.php') ?>">
    <?= $utils->input('csrf', $_SESSION['csrf']); ?>
    <input type="hidden" name="id" value="<?= $role_data->id ?>">

    <div class="panel-body">
        <?= Form::input('role_name', $lang['admin']['role_name'], $role_data->title, ['required' => true, 'maxlength' => 75]) ?>
        <?= Form::input('size_limit', $lang['admin']['size_limit'], $role_data->size_limit, ['required' => true, 'placeholder' => '150 MB'], $lang['admin']['size_limit_help']) ?>
        <?= Form::input('storage_limit', $lang['admin'][$role_data->id == 2 ? 'storage' : 'storage_limit'], $role_data->storage_limit, ['placeholder' => $lang['admin']['no_limit']], $lang['admin'][$role_data->id == 2 ? 'storage_limit_help_guests' : 'storage_limit_help']) ?>
        <?= Form::input('max_days', $lang['admin']['max_days'], ($role_data->max_days ?? 0) ?: '', ['type' => 'number', 'min' => 1, 'max' => 9999, 'placeholder' => $lang['admin']['no_limit']], $lang['admin']['max_days_help']) ?>
    </div>

    <div class="panel-foot">
        <a class="btn btn-default" href="view.php"><?= $lang['admin']['cancel'] ?></a>
        <button class="btn btn-primary" type="submit"><?= $lang['admin']['save'] ?></button>
    </div>
</form>

<?php include_once '../components/layout-footer.php'; ?>
