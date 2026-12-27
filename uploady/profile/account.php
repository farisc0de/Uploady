<?php
include_once '../session.php';
include_once 'logic/accountLogic.php';

use Uploady\Form;

$title = $lang['general']['account_settings'];

[$message, $color] = [
    'profile_updated' => [$lang['general']['edit_account_success'], 'success'],
    'api_key_replaced' => [$lang['general']['api_key_replaced'], 'success'],
    'sessions_ended' => [$lang['general']['sessions_ended'], 'success'],
    'wrong_password' => [$lang['general']['wrong_current_password'], 'danger'],
    'too_many_passwords' => [$lang['general']['too_many_passwords'], 'danger'],
    'csrf' => [$lang['general']['csrf_error'], 'danger'],
    'error' => [$lang['general']['edit_account_error'], 'danger'],
    'already_exists' => [$lang['general']['user_already_exist'], 'danger'],
    'invalid_username' => [$lang['general']['invalid_username'], 'danger'],
    'invalid_email' => [$lang['general']['no_valid_email'], 'danger'],
    'attack' => [$lang['general']['attack_error'], 'danger'],
][is_string($_GET['msg'] ?? null) ? $_GET['msg'] : ''] ?? [null, null];

$band = ['title' => $title];

include_once APP_PATH . 'components/header.php';
?>

<div class="sections">
    <?php if ($message) : ?>
        <?= $utils->alert($message, $color, $color === 'success' ? 'check-circle' : 'x-circle') ?>
    <?php endif; ?>

    <section class="section">
        <div class="section-text">
            <h2><?= $lang['general']['profile'] ?></h2>
            <p><?= $lang['general']['profile_text'] ?></p>
        </div>
        <form class="panel" method="post" action="<?= $utils->siteUrl('/profile/actions/update.php') ?>">
            <?= $utils->input('id', $data->id); ?>
            <?= $utils->input('csrf', $_SESSION['csrf']); ?>

            <div class="panel-body">
                <?= Form::input('username', $lang['general']['username'], $data->username, ['required' => true, 'maxlength' => 25, 'pattern' => '[^@]+', 'autocomplete' => 'username'], $lang['admin']['username_help']) ?>
                <?= Form::input('email', $lang['general']['email'], $data->email, ['type' => 'email', 'required' => true, 'autocomplete' => 'email']) ?>
                <?= Form::password('password', $lang['general']['new_password'], $password_texts, ['autocomplete' => 'new-password'], '', $lang['general']['keep_empty_msg']) ?>
                <?= Form::password('current_password', $lang['general']['current_password'], $password_texts, ['autocomplete' => 'current-password'], '', $lang['general']['current_password_help']) ?>
            </div>

            <div class="panel-foot">
                <button class="btn btn-primary" type="submit"><?= $lang['admin']['save'] ?></button>
            </div>
        </form>
    </section>

    <section class="section">
        <div class="section-text">
            <h2><?= $lang['general']['two_factor_authentication'] ?></h2>
            <p><?= $lang['general']['2fa_info'] ?></p>
        </div>
        <div class="panel panel-bar justify-content-between">
            <span>
                <i class="bi bi-shield-<?= $data->otp_status ? 'check' : 'exclamation' ?> me-2" aria-hidden="true"></i><?= $lang['admin']['status'] ?>
                <span class="tag ms-1 <?= $data->otp_status ? 'tag-success' : 'tag-warning' ?>"><?= $lang['admin'][$data->otp_status ? 'on' : 'off'] ?></span>
                <?php $count_backup_codes = $data->otp_status ? (new Uploady\BackupCodes($db))->count((int) $data->id) : null; ?>
                <?php if ($count_backup_codes !== null && $count_backup_codes <= 3) : ?>
                    <span class="tag tag-warning number"><?= str_replace('{count}', $count_backup_codes, $lang['general']['backup_codes_left']) ?></span>
                <?php endif; ?>
            </span>
            <a class="btn btn-default" href="<?= $utils->siteUrl('/profile/auth.php') ?>"><?= $lang['general'][$data->otp_status ? 'manage_2fa' : 'enable_two_factor_btn'] ?></a>
        </div>
    </section>

    <section class="section">
        <div class="section-text">
            <h2><?= $lang['general']['other_devices'] ?></h2>
            <p><?= $lang['general']['other_devices_text'] ?></p>
        </div>
        <form class="panel panel-body" method="post" action="<?= $utils->siteUrl('/profile/actions/sessions.php') ?>">
            <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
            <button class="btn btn-default" type="submit"><i class="bi bi-box-arrow-right me-2" aria-hidden="true"></i><?= $lang['general']['end_other_sessions'] ?></button>
        </form>
    </section>

    <section class="section" id="api">
        <div class="section-text">
            <h2><?= $lang['general']['api_key'] ?></h2>
            <p><?= $lang['general']['api_key_help'] ?></p>
        </div>
        <form class="panel" method="post" action="<?= $utils->siteUrl('/profile/actions/api_key.php') ?>">
            <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">

            <div class="panel-body">
                <?php if ($show_api_key) : ?>
                    <div class="input-row">
                        <input class="form-control" type="text" id="api_key" value="<?= $utils->html($data->api_key) ?>" readonly dir="ltr" aria-label="<?= $lang['general']['api_key'] ?>">
                        <button class="btn btn-default" type="button" data-copy-from="api_key" data-copied="<?= $lang['general']['copied'] ?>">
                            <i class="bi bi-copy me-1" aria-hidden="true"></i><span data-label><?= $lang['general']['copy'] ?></span>
                        </button>
                    </div>
                <?php else : ?>
                    <?= Form::password('api_password', $lang['general']['current_password'], $password_texts, ['autocomplete' => 'current-password', 'required' => true]) ?>
                <?php endif; ?>
            </div>
            <?php if (!$show_api_key) : ?>
                <div class="panel-foot">
                    <button class="btn btn-primary order-last" type="submit"><?= $lang['general']['show_api_key'] ?></button>
                    <button class="btn btn-default" type="submit" name="replace" value="1" data-confirm="<?= $lang['general']['replace_api_key_question'] ?>"><?= $lang['general']['replace_api_key'] ?></button>
                </div>
            <?php endif; ?>
        </form>
    </section>

    <?php if ($data->role != 3) : ?>
        <section class="section">
            <div class="section-text">
                <h2><?= $lang['general']['delete_account'] ?></h2>
                <p><?= $lang['general']['delete_account_warning'] ?></p>
            </div>
            <div class="panel panel-body">
                <button class="btn btn-outline-danger" type="button" data-bs-toggle="modal" data-bs-target="#delete-account"><?= $lang['general']['delete_account'] ?></button>
            </div>
        </section>

        <div class="modal fade" id="delete-account" tabindex="-1" aria-labelledby="delete-account-title" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <form class="modal-content" method="post" action="<?= $utils->siteUrl('/profile/actions/delete_me.php') ?>">
                    <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                    <div class="modal-body p-4">
                        <h2 class="h5" id="delete-account-title"><?= $lang['general']['delete_account'] ?>?</h2>
                        <p class="text-secondary"><?= $lang['general']['delete_account_warning'] ?></p>
                        <?= Form::password('delete_password', $lang['general']['current_password'], $password_texts, ['autocomplete' => 'current-password', 'required' => true]) ?>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-default" type="button" data-bs-dismiss="modal"><?= $lang['admin']['cancel'] ?></button>
                        <button class="btn btn-danger" type="submit"><?= $lang['general']['delete_account'] ?></button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php include_once APP_PATH . 'components/footer.php'; ?>
