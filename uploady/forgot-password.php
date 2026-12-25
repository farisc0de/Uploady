<?php
include_once 'session.php';
include_once APP_PATH . 'logic/forgetPasswordLogic.php';

use Uploady\Form;

include_once 'components/header.php';
?>

<div class="narrow">
    <h1><?= $lang['general']['forget_password_h4'] ?></h1>
    <p class="narrow-text"><?= $lang['general']['forget_password_msg'] ?></p>

    <?php if (isset($error)) : ?>
        <?= $utils->alert($error, 'danger', 'x-circle') ?>
    <?php endif; ?>
    <?php if (isset($msg)) : ?>
        <?= $utils->alert($msg, 'success', 'check-circle') ?>
    <?php endif; ?>

    <form class="panel panel-body" method="post">
        <?= $utils->input('csrf', $_SESSION['csrf']); ?>
        <?= Form::input('email', $lang['general']['email'], '', ['type' => 'email', 'required' => true, 'autocomplete' => 'email', 'autofocus' => true]) ?>
        <button class="btn btn-primary btn-lg w-100" type="submit"><?= $lang['general']['reset_password_button'] ?></button>
    </form>

    <p class="narrow-foot"><a href="<?= $utils->siteUrl('/login.php') ?>"><?= $lang['general']['back_to_login'] ?></a></p>
</div>

<?php include_once 'components/footer.php'; ?>
