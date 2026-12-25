<?php
include_once 'session.php';
include_once APP_PATH . 'logic/authLogic.php';

use Uploady\Form;

$title = $lang['general']['two_factor_authentication'];

include_once 'components/header.php';
?>

<div class="narrow">
    <h1><?= $lang['general']['two_factor_authentication'] ?></h1>
    <p class="narrow-text"><?= $lang['general']['enter_2fa_code_msg'] ?></p>

    <?php if (isset($error)) : ?>
        <?= $utils->alert($error, 'danger', 'x-circle') ?>
    <?php endif; ?>

    <form class="panel panel-body" method="post" id="login_form">
        <?= Form::input('otp_code', $lang['general']['verification_code'], '', ['class' => 'form-control form-control-lg code-input', 'inputmode' => 'numeric', 'pattern' => '[0-9]{6}', 'maxlength' => 6, 'required' => true, 'autocomplete' => 'one-time-code', 'autofocus' => true, 'dir' => 'ltr']) ?>

        <div class="form-check field">
            <input class="form-check-input" type="checkbox" id="remberme" name="remberme">
            <label class="form-check-label" for="remberme"><?= $lang['general']['trust_device'] ?></label>
        </div>

        <button class="btn btn-primary btn-lg w-100" type="submit"><?= $lang['general']['login_button'] ?></button>
    </form>
</div>

<?php include_once 'components/footer.php'; ?>
