<?php
include_once 'session.php';
include_once APP_PATH . 'logic/activationLogic.php';
include_once 'components/header.php';
?>

<div class="narrow">
    <h1><?= $lang['general']['activation_title'] ?></h1>

    <?= $utils->alert($msg, $activated ? 'success' : 'warning', $activated ? 'check-circle' : 'exclamation-triangle') ?>

    <?php if ($activated) : ?>
        <a class="btn btn-primary btn-lg w-100" href="<?= $utils->siteUrl('/login.php') ?>"><?= $lang['general']['go_to_login'] ?></a>
    <?php else : ?>
        <a class="btn btn-primary btn-lg w-100" href="<?= $utils->siteUrl('/resend-activation.php') ?>"><?= $lang['general']['resend_activation_button'] ?></a>
        <p class="narrow-foot"><a href="<?= $utils->siteUrl('/login.php') ?>"><?= $lang['general']['back_to_login'] ?></a></p>
    <?php endif; ?>
</div>

<?php include_once 'components/footer.php'; ?>
