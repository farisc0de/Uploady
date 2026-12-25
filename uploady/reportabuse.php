<?php
include_once 'session.php';
include_once APP_PATH . 'logic/reportAbuseLogic.php';

use Uploady\Form;

[$message, $color] = [
    'report_sent' => [$lang['general']['report_abuse_success'], 'success'],
    'already_reported' => [$lang['general']['already_reported'], 'info'],
    'file_not_found' => [$lang['general']['report_file_not_found'], 'danger'],
    'invalid_email' => [$lang['general']['invalid_email'], 'danger'],
    'csrf' => [$lang['general']['csrf_error'], 'danger'],
    'recaptcha' => [$lang['general']['recaptcha_failed'], 'danger'],
    'too_many' => [$lang['general']['too_many_requests'], 'danger'],
    'report_failed' => [$lang['general']['report_abuse_failed'], 'danger'],
][is_string($_GET['msg'] ?? null) ? $_GET['msg'] : ''] ?? [null, null];

include_once 'components/header.php';
?>

<div class="account">
    <div>
        <h1><?= $lang['general']['report_abuse_title'] ?></h1>
        <p class="narrow-text"><?= $lang['general']['report_abuse_info'] ?></p>
    </div>

    <?php if ($message) : ?>
        <?= $utils->alert($message, $color, ['success' => 'check-circle', 'info' => 'info-circle', 'danger' => 'x-circle'][$color]) ?>
    <?php endif; ?>

    <?php if (!in_array($color, ['success', 'info'], true)) : ?>
        <form class="panel" method="post" action="<?= $utils->siteUrl('/actions/reportabuse.php') ?>">
            <?= $utils->input('csrf', $_SESSION['csrf']); ?>
            <input type="hidden" name="fileid" value="<?= $utils->html($fileID) ?>">

            <div class="panel-body">
                <?php if ($reported_name !== null) : ?>
                    <p class="reported-file">
                        <span class="file-icon" aria-hidden="true"><i class="bi bi-<?= $handler->getIcon($reported_name) ?>"></i></span>
                        <strong class="text-break"><?= $utils->html($reported_name) ?></strong>
                    </p>
                <?php endif; ?>

                <?= Form::select('abusetype', $lang['general']['abuse_type'], [
                    '' => $lang['admin']['please_select'],
                    'copyright' => $lang['general']['copyright_violation'],
                    'illegal' => $lang['general']['illegal_content'],
                    'harmful' => $lang['general']['harmful_content'],
                    'other' => $lang['general']['other'],
                ], '', ['required' => true]) ?>
                <?= Form::textarea('fileabusenote', $lang['general']['abuse_details'], '', ['rows' => 5, 'required' => true, 'maxlength' => 5000], $lang['general']['please_provide_details']) ?>
                <?= Form::input('emailaddress', $lang['general']['your_email'], '', ['type' => 'email', 'required' => true, 'autocomplete' => 'email'], $lang['general']['email_privacy_note']) ?>

                <!-- Bots fill in this field. Visitors and screen readers do not see it -->
                <div class="d-none" aria-hidden="true">
                    <label for="website">Website</label>
                    <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
                </div>

                <?php include 'components/recaptcha-input.php'; ?>
            </div>

            <div class="panel-foot">
                <button class="btn btn-primary" type="submit"><?= $lang['general']['report_abuse_button'] ?></button>
            </div>
        </form>
    <?php endif; ?>
</div>

<?php include_once 'components/recaptcha.php'; ?>
<?php include_once 'components/footer.php'; ?>
