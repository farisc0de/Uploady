<?php
include_once '../session.php';
include_once 'logic/editLogic.php';

use Uploady\Form;

$page_title = $lang['admin']['change_address'];
$page_parent = ['/admin/pages/view.php', $lang['admin']['pages']];

include_once '../components/layout-header.php';
?>

<form class="panel form-panel" method="post" action="<?= $utils->siteUrl('/admin/pages/actions/update.php') ?>">
    <?= $utils->input('csrf', $_SESSION['csrf']); ?>
    <input type="hidden" name="pageid" value="<?= (int) $_GET['pageid'] ?>">

    <div class="panel-body">
        <?= Form::input('slug', $lang['admin']['page_address'], $slug, ['required' => true], $lang['admin']['page_address_help']) ?>
    </div>

    <div class="panel-foot">
        <a class="btn btn-default" href="view.php"><?= $lang['admin']['cancel'] ?></a>
        <button class="btn btn-primary" type="submit"><?= $lang['admin']['save'] ?></button>
    </div>
</form>

<?php include_once '../components/layout-footer.php'; ?>
