<?php
include_once 'session.php';
include_once APP_PATH . 'logic/deleteLogic.php';
include_once 'components/header.php';
?>

<div class="notice panel">
    <i class="bi bi-trash" aria-hidden="true"></i>
    <h1><?= $msg ?></h1>

    <?php if (isset($confirm)) : ?>
        <p class="text-break"><?= $utils->html($file->filename) ?></p>
        <form method="post">
            <?= $utils->input('csrf', $_SESSION['csrf']); ?>
            <button class="btn btn-danger" type="submit"><?= $lang['general']['delete_file_title'] ?></button>
        </form>
    <?php else : ?>
        <a class="btn btn-default" href="<?= $utils->siteUrl('/index.php') ?>"><?= $lang['general']['back_to_home'] ?></a>
    <?php endif; ?>
</div>

<?php include_once 'components/footer.php'; ?>
