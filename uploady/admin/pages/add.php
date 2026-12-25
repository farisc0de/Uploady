<?php
include_once '../session.php';

use Uploady\Form;

$page_title = $lang['admin']['new_page'];
$page_parent = ['/admin/pages/view.php', $lang['admin']['pages']];

include_once '../components/layout-header.php';
?>

<form class="panel form-panel" method="post" action="<?= $utils->siteUrl('/admin/pages/actions/add.php') ?>">
    <?= $utils->input('csrf', $_SESSION['csrf']); ?>

    <div class="panel-body">
        <?= Form::input('slug', $lang['admin']['page_address'], '', ['required' => true, 'placeholder' => 'faq'], $lang['admin']['page_address_help']) ?>
    </div>

    <div class="panel-foot">
        <a class="btn btn-default" href="view.php"><?= $lang['admin']['cancel'] ?></a>
        <button class="btn btn-primary" type="submit"><?= $lang['admin']['create_page'] ?></button>
    </div>
</form>

<?php include_once '../components/layout-footer.php'; ?>
