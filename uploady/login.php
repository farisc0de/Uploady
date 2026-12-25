<?php
include_once 'session.php';
include_once APP_PATH . 'logic/loginLogic.php';

use Uploady\Form;

include_once 'components/header.php';
?>

<div class="auth panel">
    <?php include_once 'components/auth-side.php'; ?>

    <div class="auth-main">
        <h1><?= $lang['general']['welcome_back'] ?></h1>
        <?php if ($can_sign_up) : ?>
            <p class="narrow-text"><a href="<?= $utils->siteUrl('/signup.php') ?>"><?= $lang['general']['signup_cta_msg'] ?></a></p>
        <?php endif ?>

        <?php if (isset($error)) : ?>
            <?= $utils->alert($error, 'danger', 'x-circle') ?>
        <?php elseif (($_GET['msg'] ?? '') === 'delete') : ?>
            <?= $utils->alert($lang['general']['account_deleted'], 'success', 'check-circle') ?>
        <?php endif; ?>

        <?php if (isset($can_resend_activation)) : ?>
            <p><a href="<?= $utils->siteUrl('/resend-activation.php') ?>"><?= $lang['general']['resend_activation_button'] ?></a></p>
        <?php endif; ?>

        <form method="post" id="login_form">
            <?= $utils->input('csrf', $_SESSION['csrf']); ?>
            <?= Form::input('username', $lang['general']['username'], $sent('username'), ['required' => true, 'autocomplete' => 'username', 'autofocus' => true]) ?>
            <?= Form::password('password', $lang['general']['password'], $password_texts, ['required' => true, 'autocomplete' => 'current-password'], '<a href="' . $utils->siteUrl('/forgot-password.php') . '">' . $lang['general']['forget_password'] . '</a>') ?>
            <?php include_once 'components/recaptcha-input.php'; ?>
            <button class="btn btn-primary btn-lg w-100" type="submit"><?= $lang['general']['login_button'] ?></button>
        </form>
    </div>
</div>

<?php include_once 'components/recaptcha.php'; ?>
<?php include_once 'components/footer.php'; ?>
