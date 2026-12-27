<?php
include_once '../session.php';
include_once 'logic/authLogic.php';

use Uploady\Form;

$title = $lang['general']['two_factor_authentication'];

[$message, $color] = [
    'two_factor_enabled' => [$lang['general']['enable_two_factor_success'], 'success'],
    'two_factor_disabled' => [$lang['general']['disable_two_factor_success'], 'success'],
    'wrong_password' => [$lang['general']['wrong_current_password'], 'danger'],
    'too_many_passwords' => [$lang['general']['too_many_passwords'], 'danger'],
    'csrf' => [$lang['general']['csrf_error'], 'danger'],
    'error' => [$lang['general']['two_factor_auth_failed'], 'danger'],
][is_string($_GET['msg'] ?? null) ? $_GET['msg'] : ''] ?? [null, null];

$band = [
    'title' => $title,
    'text' => $lang['general']['2fa_info'],
    'back' => ['/profile/account.php', $lang['general']['back_to_account']],
];

include_once APP_PATH . 'components/header.php';
?>

<div class="sections sections-narrow">
    <?php if ($message) : ?>
        <?= $utils->alert($message, $color, $color === 'success' ? 'check-circle' : 'x-circle') ?>
    <?php endif; ?>

    <form class="panel" method="post" action="<?= $utils->siteUrl('/profile/actions/auth.php') ?>">
        <?= $utils->input('csrf', $_SESSION['csrf']); ?>

        <?php if ($data->otp_status) : ?>
            <div class="panel-body">
                <h2 class="h6"><i class="bi bi-shield-check me-2" aria-hidden="true"></i><?= $lang['general']['2fa_enabled'] ?></h2>
                <p class="text-secondary"><?= $lang['general']['disable_warning'] ?></p>
                <?= Form::password('current_password', $lang['general']['current_password'], $password_texts, ['autocomplete' => 'current-password', 'required' => true]) ?>
            </div>
            <div class="panel-foot">
                <button class="btn btn-danger" type="submit" name="disable"><?= $lang['general']['disable_two_factor_btn'] ?></button>
            </div>
        <?php else : ?>
            <ol class="steps">
                <li>
                    <p><?= $lang['general']['2fa_setup_info'] ?></p>
                    <img class="qr-code" src="<?= $auth->getQRCodeImageAsDataUri('Uploady: ' . $_SESSION['username'], $secret) ?>" alt="<?= $lang['general']['scan_with_app'] ?>" width="180" height="180">
                </li>
                <li>
                    <p><?= $lang['general']['2fa_backup_note'] ?> <?= $lang['general']['2fa_code_required'] ?></p>
                    <label class="form-label" for="otp_secret"><?= $lang['general']['backup_key'] ?></label>
                    <div class="input-row">
                        <input class="form-control" type="text" id="otp_secret" name="otp_secret" value="<?= $secret ?>" readonly dir="ltr">
                        <button class="btn btn-default" type="button" data-copy-from="otp_secret" data-copied="<?= $lang['general']['copied'] ?>">
                            <i class="bi bi-copy me-1" aria-hidden="true"></i><span data-label><?= $lang['general']['copy'] ?></span>
                        </button>
                    </div>
                </li>
                <li>
                    <?= Form::input('otp_code', $lang['general']['enter_2fa_code_msg'], '', ['class' => 'form-control code-input', 'inputmode' => 'numeric', 'pattern' => '[0-9]{6}', 'maxlength' => 6, 'required' => true, 'autocomplete' => 'one-time-code', 'dir' => 'ltr']) ?>
                </li>
                <li>
                    <?= Form::password('current_password', $lang['general']['current_password'], $password_texts, ['autocomplete' => 'current-password', 'required' => true]) ?>
                </li>
            </ol>
            <div class="panel-foot">
                <button class="btn btn-primary" type="submit" name="enable"><?= $lang['general']['enable_two_factor_btn'] ?></button>
            </div>
        <?php endif; ?>
    </form>
</div>

<?php include_once APP_PATH . 'components/footer.php'; ?>
