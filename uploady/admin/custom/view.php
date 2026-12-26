<?php
include_once '../session.php';

$page_title = $lang['admin']['custom_code'];
$page_text = $lang['admin']['custom_code_text'];
$page_scripts = ['vendor/ace/ace.js', 'js/code-editor.js'];

include_once '../components/layout-header.php';
?>

<?= $utils->input('csrf', $_SESSION['csrf']); ?>

<div class="alert alert-info" role="note">
    <p class="mb-1"><?= $lang['admin']['custom_code_private'] ?></p>
    <?php $safe_url = $utils->siteUrl('/login.php?safe=1'); ?>
    <?= $lang['admin']['custom_code_safe'] ?> <a class="alert-link text-break" href="<?= $safe_url ?>" target="_blank" dir="ltr"><?= $safe_url ?></a>
</div>

<?php foreach (['css' => 'CSS', 'js' => 'JavaScript'] as $type => $title) : ?>
    <section class="panel mb-4" data-code="<?= $type ?>" data-url="<?= $utils->siteUrl('/admin/custom/actions/save.php') ?>">
        <div class="panel-bar"><h2 class="h6 mb-0" id="title-<?= $type ?>"><?= $title ?></h2></div>
        <div class="code-editor" dir="ltr" data-editor><?= htmlspecialchars(Uploady\CustomFiles::code($type), ENT_QUOTES, 'UTF-8') ?></div>
        <div class="panel-foot">
            <span class="me-auto" role="status" data-result data-saved="<?= $lang['admin']['code_saved'] ?>" data-error="<?= $lang['admin']['msg_error'] ?>"></span>
            <button class="btn btn-primary" type="button"><?= $lang['admin']['save'] ?></button>
        </div>
    </section>
<?php endforeach; ?>

<?php include_once '../components/layout-footer.php'; ?>
