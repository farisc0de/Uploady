<?php
include_once '../session.php';
include_once 'logic/addLogic.php';

use Uploady\Form;

$page_title = $lang['admin']['new_user'];
$page_parent = ['/admin/users/view.php', $lang['admin']['users']];

include_once '../components/layout-header.php';
?>

<form class="panel form-panel" method="post" action="<?= $utils->siteUrl('/admin/users/actions/new.php') ?>">
    <?= $utils->input('csrf', $_SESSION['csrf']); ?>

    <div class="panel-body">
        <?= Form::input('username', $lang['admin']['username'], '', ['required' => true, 'maxlength' => 25, 'pattern' => '[^@]+', 'autocomplete' => 'off'], $lang['admin']['username_help']) ?>
        <?= Form::input('email', $lang['admin']['email'], '', ['type' => 'email', 'required' => true, 'autocomplete' => 'off']) ?>
        <?= Form::input('password', $lang['admin']['password'], '', ['type' => 'password', 'required' => true, 'autocomplete' => 'new-password']) ?>
        <?= Form::select('role', $lang['admin']['role'], array_column($roles, 'title', 'id'), 1) ?>
        <?= Form::switch('is_active', $lang['admin']['is_active'], true, $lang['admin']['is_active_help']) ?>
    </div>

    <div class="panel-foot">
        <a class="btn btn-default" href="view.php"><?= $lang['admin']['cancel'] ?></a>
        <button class="btn btn-primary" type="submit"><?= $lang['admin']['create_user'] ?></button>
    </div>
</form>

<?php include_once '../components/layout-footer.php'; ?>
