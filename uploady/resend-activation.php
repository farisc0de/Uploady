<?php
include_once 'session.php';
include_once APP_PATH . 'logic/resendActivationLogic.php';

use Uploady\Form;

include_once 'components/header.php';
?>

<div class="narrow">
    <h1><?= $lang['general']['resend_activation_title'] ?></h1>
    <p class="narrow-text"><?= $lang['general']['resend_activation_msg'] ?></p>

    <?php if (isset($error)) : ?>
        <?= $utils->alert($error, 'danger', 'x-circle') ?>
    <?php endif; ?>
    <?php if (isset($msg)) : ?>
        <?= $utils->alert($msg, 'success', 'check-circle') ?>
    <?php endif; ?>

    <form class="panel panel-body" method="post">
        <?= $utils->input('csrf', $_SESSION['csrf']); ?>
        <?= Form::input('email', $lang['general']['email'], '', ['type' => 'email', 'required' => true, 'autocomplete' => 'email', 'autofocus' => true]) ?>
        <?php include_once 'components/recaptcha-input.php'; ?>
        <button class="btn btn-primary btn-lg w-100" type="submit"><?= $lang['general']['resend_activation_button'] ?></button>
    </form>

    <p class="narrow-foot"><a href="<?= $utils->siteUrl('/login.php') ?>"><?= $lang['general']['back_to_login'] ?></a></p>
</div>

<?php include_once 'components/recaptcha.php'; ?>
<?php include_once 'components/footer.php'; ?>
