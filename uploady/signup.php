<?php
include_once 'session.php';
include_once APP_PATH . 'logic/signupLogic.php';

use Uploady\Form;

include_once 'components/header.php';
?>

<div class="narrow">
    <h1><?= $lang['general']['create_account'] ?></h1>

    <?php if (isset($error)) : ?>
        <?= $utils->alert($error, 'danger', 'x-circle') ?>
    <?php endif; ?>
    <?php if (isset($msg)) : ?>
        <?= $utils->alert($msg, 'success', 'check-circle') ?>
    <?php endif; ?>

    <?php if (isset($can_resend_activation)) : ?>
        <p><a href="<?= $utils->siteUrl('/resend-activation.php') ?>"><?= $lang['general']['resend_activation_button'] ?></a></p>
    <?php endif; ?>

    <?php if (!isset($msg)) : ?>
        <form class="panel panel-body" method="post">
            <?= $utils->input('csrf', $_SESSION['csrf']); ?>
            <?= Form::input('username', $lang['general']['username'], $sent('username'), ['required' => true, 'maxlength' => 25, 'pattern' => '[^@]+', 'autocomplete' => 'username', 'autofocus' => true], $lang['admin']['username_help']) ?>
            <?= Form::input('email', $lang['general']['email'], $sent('email'), ['type' => 'email', 'required' => true, 'autocomplete' => 'email']) ?>
            <?= Form::password('password', $lang['general']['password'], $password_texts, ['required' => true, 'autocomplete' => 'new-password']) ?>

            <div class="strength" data-strength="password" data-score="0" data-texts="<?= htmlspecialchars(json_encode([$lang['general']['password_weak'], $lang['general']['password_fair'], $lang['general']['password_good'], $lang['general']['password_strong']]), ENT_QUOTES, 'UTF-8') ?>">
                <span class="strength-bar"></span>
                <span class="form-text"><?= $lang['general']['password_strength'] ?> <strong data-text role="status"></strong></span>
            </div>

            <div class="form-check field">
                <input class="form-check-input" type="checkbox" id="tos" required>
                <label class="form-check-label" for="tos"><?= $lang['general']['i_agree'] ?> <a href="<?= $utils->siteUrl('/page.php?s=terms') ?>" target="_blank"><?= $lang['general']['tos'] ?></a></label>
            </div>

            <?php include 'components/recaptcha-input.php'; ?>
            <button class="btn btn-primary btn-lg w-100" type="submit"><?= $lang['general']['signup_button'] ?></button>
        </form>
    <?php endif; ?>

    <p class="narrow-foot"><a href="<?= $utils->siteUrl('/login.php') ?>"><?= $lang['general']['login_cta_msg'] ?></a></p>
</div>

<?php include_once 'components/recaptcha.php'; ?>
<?php include_once 'components/footer.php'; ?>
