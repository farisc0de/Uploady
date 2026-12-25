<?php
include_once 'session.php';

$title = $lang['general']['maintenance_mode_title'];

include_once 'components/header.php';
?>

<div class="notice panel">
    <i class="bi bi-tools" aria-hidden="true"></i>
    <h1><?= $lang['general']['maintenance_mode_title'] ?></h1>
    <p><?= $lang['general']['maintenance_mode_body'] ?></p>
    <a class="btn btn-default" href="<?= $utils->siteUrl('/index.php') ?>"><?= $lang['general']['refresh_page'] ?></a>
</div>

<?php include_once 'components/footer.php'; ?>
