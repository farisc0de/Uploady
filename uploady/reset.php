<?php
include_once 'session.php';
include_once APP_PATH . 'logic/resetPasswordLogic.php';

use Uploady\Form;

$attributes = [
    'required' => true,
    'autocomplete' => 'new-password',
    'pattern' => '(?=.*[A-Z])(?=.*[a-z])(?=.*[\d\W]).{8,}',
    'title' => $lang['general']['password_pattern_msg'],
];

include_once 'components/header.php';
?>

<div class="narrow">
    <h1><?= $lang['general']['reset_password_header'] ?></h1>

    <?php if (isset($err)) : ?>
        <?= $utils->alert($err, 'danger', 'x-circle') ?>
    <?php endif; ?>

    <?php if (isset($msg)) : ?>
        <?= $utils->alert($msg, 'success', 'check-circle') ?>
        <a class="btn btn-primary btn-lg w-100" href="<?= $utils->siteUrl('/login.php') ?>"><?= $lang['general']['go_to_login'] ?></a>
    <?php else : ?>
        <form class="panel panel-body" method="post">
            <?= Form::password('password', $lang['general']['new_password'], $password_texts, $attributes + ['autofocus' => true], '', $lang['general']['password_requirements']) ?>
            <?= Form::password('confirmPassword', $lang['general']['confirm_password'], $password_texts, $attributes + ['data-same-as' => 'password', 'data-error' => $lang['general']['passwords_dont_match']]) ?>
            <button class="btn btn-primary btn-lg w-100" type="submit"><?= $lang['general']['reset_password_button'] ?></button>
        </form>

        <p class="narrow-foot"><a href="<?= $utils->siteUrl('/login.php') ?>"><?= $lang['general']['back_to_login'] ?></a></p>
    <?php endif; ?>
</div>

<?php include_once 'components/footer.php'; ?>
