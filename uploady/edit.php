<?php
include_once 'session.php';
include_once APP_PATH . 'logic/editFileLogic.php';

use Uploady\Form;

$is_image = in_array($file_data['filetype'] ?? '', $image_mime);
$page_scripts = $is_image ? ['vendor/camansjs/dist/caman.full.min.js', 'js/editor.js'] : [];
$file_page = $utils->siteUrl('/download.php?file_id=' . urlencode($file->file_id));

$band = [
    'title' => $file_data['filename'],
    'text' => '<span dir="ltr">' . $utils->html($file_data['filesize']) . '</span>',
    'back' => isset($_SESSION['loggedin']) ? ['/profile/my_files.php', $lang['general']['my_files']] : null,
    'actions' => '<a class="btn btn-default" href="' . $file_page . '">' . $lang['admin']['open_page'] . '</a>',
];

include_once 'components/header.php';
?>

<div class="sections">
    <?php if (isset($_GET['success'])) : ?>
        <?= $utils->alert($lang['general']['file_settings_saved'], 'success', 'check-circle') ?>
    <?php endif; ?>

    <section class="section">
        <div class="section-text">
            <h2><label for="file_link"><?= $lang['general']['share_file'] ?></label></h2>
            <p><?= $lang['general']['share_file_text'] ?></p>
        </div>
        <div class="panel panel-body">
            <div class="input-row">
                <input class="form-control" type="text" id="file_link" value="<?= $file_page ?>" readonly dir="ltr">
                <button class="btn btn-primary" type="button" data-copy-from="file_link" data-copied="<?= $lang['general']['copied'] ?>">
                    <i class="bi bi-copy me-1" aria-hidden="true"></i><span data-label><?= $lang['general']['copy_link'] ?></span>
                </button>
            </div>
        </div>
    </section>

    <section class="section">
        <div class="section-text">
            <h2><?= $lang['general']['expiry_title'] ?></h2>
            <p><?= $lang['general']['expiry_text'] ?></p>
        </div>
        <form class="panel" id="delete_form" method="post" action="<?= $utils->siteUrl('/actions/update_file.php?action=delete_settings') ?>">
            <?= $utils->input('csrf', $_SESSION['csrf']); ?>
            <input type="hidden" name="file_id" value="<?= $utils->html($file->file_id) ?>">

            <div class="panel-body field-row">
                <?= Form::input('days', $lang['general']['delete_after_days'], (int) $file_settings['delete_at']['days'], ['type' => 'number', 'min' => 0, 'required' => true], $lang['general']['zero_means_never']) ?>
                <?= Form::input('downloads', $lang['general']['delete_after_downloads'], (int) $file_settings['delete_at']['downloads'], ['type' => 'number', 'min' => 0, 'required' => true], $lang['general']['zero_means_unlimited']) ?>
            </div>
            <div class="panel-foot">
                <button class="btn btn-primary" type="submit"><?= $lang['admin']['save'] ?></button>
            </div>
        </form>
    </section>

    <?php if ($is_image) : ?>
        <section class="panel" data-image-editor data-type="<?= $utils->html($file_data['filetype']) ?>" data-name="<?= htmlspecialchars($file_data['filehash'], ENT_QUOTES, 'UTF-8') ?>" data-url="<?= $utils->siteUrl('/actions/update_file.php?action=edit_image') ?>" data-error="<?= $lang['general']['upload_failed'] ?>">
            <div class="panel-bar"><h2 class="h6 mb-0"><?= $lang['general']['image_editor'] ?></h2></div>

            <div class="editor">
                <div class="editor-image">
                    <img id="canvas" src="<?= $picture ?>" alt="<?= $utils->html($file_data['filename']) ?>">
                </div>

                <div class="editor-tools">
                    <?php foreach ($filters as $filter => [$min, $max]) : ?>
                        <div>
                            <label class="form-label" for="filter-<?= $filter ?>"><?= $lang['general']['filter_' . strtolower($filter)] ?></label>
                            <input class="form-range" type="range" id="filter-<?= $filter ?>" data-filter="<?= $filter ?>" min="<?= $min ?>" max="<?= $max ?>" value="0">
                        </div>
                    <?php endforeach; ?>

                    <?= Form::select('effects', $lang['general']['effects_title'], ['' => $lang['general']['select_effect']] + $effects) ?>
                </div>
            </div>

            <div class="panel-foot">
                <span class="me-auto" role="status" data-result></span>
                <button class="btn btn-default" type="button" data-reset><?= $lang['general']['remove_filter_btn'] ?></button>
                <button class="btn btn-primary" type="button" data-save><?= $lang['general']['save_image_btn'] ?></button>
            </div>
        </section>
    <?php endif; ?>
</div>

<?php include_once 'components/footer.php'; ?>
