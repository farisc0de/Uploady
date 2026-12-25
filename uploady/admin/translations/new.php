<?php
include_once '../session.php';
include_once 'logic/new.php';

use Uploady\Form;

$page_title = $lang['admin']['new_translation'];
$page_parent = ['/admin/translations/view.php', $lang['admin']['page_translations']];
$page_styles = ['vendor/suneditor/suneditor.min.css', 'vendor/suneditor/suneditor-contents.min.css'];
$page_scripts = ['vendor/suneditor/suneditor.min.js', 'js/page-editor.js'];
$select = ['' => $lang['admin']['please_select']];

include_once '../components/layout-header.php';
?>

<form class="panel" method="post" action="<?= $utils->siteUrl('/admin/translations/actions/new.php') ?>">
    <?= $utils->input('csrf', $_SESSION['csrf']); ?>

    <div class="panel-body">
        <div class="field-row">
            <?= Form::select('page_id', $lang['admin']['page'], $select + $pages, $_GET['page'] ?? '', ['required' => true]) ?>
            <?= Form::select('lang_id', $lang['admin']['language'], $select + $languages, $_GET['language'] ?? '', ['required' => true]) ?>
        </div>
        <?= Form::input('title', $lang['admin']['page_name'], '', ['required' => true]) ?>
        <?= Form::textarea('page_content', $lang['admin']['page_content'], '', ['name' => 'content', 'rows' => 15]) ?>
    </div>

    <div class="panel-foot">
        <a class="btn btn-default" href="view.php"><?= $lang['admin']['cancel'] ?></a>
        <button class="btn btn-primary" type="submit"><?= $lang['admin']['save'] ?></button>
    </div>
</form>

<?php include_once '../components/layout-footer.php'; ?>
