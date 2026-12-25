<?php
include_once 'session.php';

$title = $lang['general']['token_expired_title'];

include_once 'components/header.php';
?>

<div class="narrow">
    <h1><?= $lang['general']['token_expired_head'] ?></h1>
    <p class="narrow-text"><?= $lang['general']['token_expired_help'] ?></p>

    <a class="btn btn-primary btn-lg w-100" href="<?= $utils->siteUrl('/forgot-password.php') ?>"><?= $lang['general']['request_new_link'] ?></a>
    <p class="narrow-foot"><a href="<?= $utils->siteUrl('/login.php') ?>"><?= $lang['general']['back_to_login'] ?></a></p>
</div>

<?php include_once 'components/footer.php'; ?>
