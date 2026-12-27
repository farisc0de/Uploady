<?php
include_once '../session.php';
include_once 'logic/addLogic.php';

use Uploady\Form;

$page_title = $lang['admin']['new_role'];
$page_parent = ['/admin/roles/view.php', $lang['admin']['roles']];

include_once '../components/layout-header.php';
?>

<form class="panel form-panel" method="post">
    <?= $utils->input('csrf', $_SESSION['csrf']); ?>

    <div class="panel-body">
        <?= Form::input('role_name', $lang['admin']['role_name'], '', ['required' => true, 'maxlength' => 75]) ?>
        <?= Form::input('size_limit', $lang['admin']['size_limit'], '', ['required' => true, 'placeholder' => '150 MB'], $lang['admin']['size_limit_help']) ?>
        <?= Form::input('storage_limit', $lang['admin']['storage_limit'], '', ['placeholder' => $lang['admin']['no_limit']], $lang['admin']['storage_limit_help']) ?>
        <?= Form::input('max_days', $lang['admin']['max_days'], '', ['type' => 'number', 'min' => 1, 'max' => 9999, 'placeholder' => $lang['admin']['no_limit']], $lang['admin']['max_days_help']) ?>
    </div>

    <div class="panel-foot">
        <a class="btn btn-default" href="view.php"><?= $lang['admin']['cancel'] ?></a>
        <button class="btn btn-primary" type="submit"><?= $lang['admin']['create_role'] ?></button>
    </div>
</form>

<?php include_once '../components/layout-footer.php'; ?>
