<?php
include_once '../session.php';
include_once 'logic/edit.php';

use Uploady\Form;

$page_title = $utils->html($translation->title);
$page_text = $language_names[$translation->language_id] ?? '';
$page_parent = ['/admin/translations/view.php', $lang['admin']['page_translations']];
$page_styles = ['vendor/suneditor/suneditor.min.css', 'vendor/suneditor/suneditor-contents.min.css'];
$page_scripts = ['vendor/suneditor/suneditor.min.js', 'js/page-editor.js'];

include_once '../components/layout-header.php';
?>

<form class="panel" method="post" action="<?= $utils->siteUrl('/admin/translations/actions/edit.php') ?>">
    <?= $utils->input('csrf', $_SESSION['csrf']); ?>
    <input type="hidden" name="page_id" value="<?= $translation->page_id ?>">
    <input type="hidden" name="lang_id" value="<?= $translation->language_id ?>">

    <div class="panel-body">
        <?= Form::input('title', $lang['admin']['page_name'], htmlspecialchars($translation->title, ENT_QUOTES, 'UTF-8'), ['required' => true]) ?>
        <div class="field">
            <label class="form-label" for="page_content"><?= $lang['admin']['page_content'] ?></label>
            <textarea class="form-control" id="page_content" name="content" rows="15"><?= htmlspecialchars($translation->content, ENT_QUOTES, 'UTF-8') ?></textarea>
        </div>
    </div>

    <div class="panel-foot">
        <a class="btn btn-default" href="view.php"><?= $lang['admin']['cancel'] ?></a>
        <button class="btn btn-primary" type="submit"><?= $lang['admin']['save'] ?></button>
    </div>
</form>

<?php include_once '../components/layout-footer.php'; ?>
