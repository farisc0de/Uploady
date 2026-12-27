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
    'backup_code_used' => [$lang['general']['backup_code_used'], 'warning'],
    'backup_codes_created' => [$lang['general']['backup_codes_created'], 'success'],
    'backup_codes_error' => [$lang['general']['backup_codes_error'], 'danger'],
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
        <?= $utils->alert($message, $color, ['success' => 'check-circle', 'warning' => 'exclamation-triangle'][$color] ?? 'x-circle') ?>
    <?php endif; ?>

    <?php if ($new_backup_codes) : ?>
        <?php $codes_text = implode("\n", $new_backup_codes); ?>
        <section class="panel" aria-labelledby="new-codes">
            <div class="panel-body">
                <h2 class="h6" id="new-codes"><?= $lang['general']['save_backup_codes'] ?></h2>
                <p class="text-secondary"><?= $lang['general']['save_backup_codes_text'] ?></p>
                <ul class="backup-codes" dir="ltr">
                    <?php foreach ($new_backup_codes as $code) : ?>
                        <li><?= $code ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <div class="panel-foot">
                <a class="btn btn-primary order-last" href="data:text/plain;charset=utf-8,<?= rawurlencode("Uploady ({$data->username}) " . SITE_URL . "\n\n{$codes_text}\n") ?>" download="uploady-backup-codes.txt">
                    <i class="bi bi-download me-1" aria-hidden="true"></i><?= $lang['general']['download'] ?>
                </a>
                <button class="btn btn-default" type="button" data-copy="<?= $codes_text ?>" data-copied="<?= $lang['general']['copied'] ?>">
                    <i class="bi bi-copy me-1" aria-hidden="true"></i><span data-label><?= $lang['general']['copy'] ?></span>
                </button>
            </div>
        </section>
    <?php elseif ($data->otp_status) : ?>
        <form class="panel" method="post" action="<?= $utils->siteUrl('/profile/actions/auth.php') ?>">
            <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
            <div class="panel-body">
                <h2 class="h6">
                    <?= $lang['general']['backup_codes'] ?>
                    <span class="tag ms-1 number <?= $count_backup_codes > 3 ? 'tag-success' : 'tag-warning' ?>"><?= str_replace('{count}', $count_backup_codes, $lang['general']['backup_codes_left']) ?></span>
                </h2>
                <p class="text-secondary"><?= $lang['general']['backup_codes_text'] ?></p>
                <?= Form::password('codes_password', $lang['general']['current_password'], $password_texts, ['autocomplete' => 'current-password', 'required' => true]) ?>
            </div>
            <div class="panel-foot">
                <button class="btn btn-default" type="submit" name="codes" value="1" <?= $count_backup_codes ? 'data-confirm="' . $lang['general']['replace_backup_codes_question'] . '"' : '' ?>><?= $lang['general']['create_backup_codes'] ?></button>
            </div>
        </form>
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
