<?php
include_once '../session.php';

use Uploady\Form;

$page_title = $lang['admin']['new_page'];
$page_parent = ['/admin/pages/view.php', $lang['admin']['pages']];
$page_styles = ['vendor/suneditor/suneditor.min.css', 'vendor/suneditor/suneditor-contents.min.css'];
$page_scripts = ['vendor/suneditor/suneditor.min.js', 'js/page-editor.js'];
$languages = array_column($localization->getActiveLanguages(), 'language', 'id');
$current_language = $localization->getLanguageByCode($localization->getLanguage())->id ?? '';

include_once '../components/layout-header.php';
?>

<form class="panel" method="post" action="<?= $utils->siteUrl('/admin/pages/actions/add.php') ?>">
    <?= $utils->input('csrf', $_SESSION['csrf']); ?>

    <div class="panel-body">
        <div class="field-row">
            <?= Form::input('title', $lang['admin']['page_name'], '', ['required' => true, 'data-slug-for' => 'slug']) ?>
            <?= Form::select('lang_id', $lang['admin']['language'], $languages, $current_language, [], $lang['admin']['page_language_help']) ?>
        </div>
        <?= Form::input('slug', $lang['admin']['page_address'], '', ['required' => true, 'placeholder' => 'faq', 'dir' => 'ltr'], $lang['admin']['page_address_help']) ?>
        <?= Form::textarea('page_content', $lang['admin']['page_content'], '', ['name' => 'content', 'rows' => 15]) ?>
        <?= Form::switch('in_menu', $lang['admin']['in_menu'], true, $lang['admin']['in_menu_help']) ?>
    </div>

    <div class="panel-foot">
        <a class="btn btn-default" href="view.php"><?= $lang['admin']['cancel'] ?></a>
        <button class="btn btn-primary" type="submit"><?= $lang['admin']['create_page'] ?></button>
    </div>
</form>

<?php include_once '../components/layout-footer.php'; ?>
