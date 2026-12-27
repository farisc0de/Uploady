<?php
include_once 'session.php';
include_once APP_PATH . 'logic/editFileLogic.php';

use Uploady\Form;

$is_image = in_array($file_data['filetype'] ?? $file_data['filemime'] ?? '', $image_mime);
$page_scripts = $is_image ? ['vendor/camansjs/dist/caman.full.min.js', 'js/editor.js'] : [];
$has_password = (new Uploady\FileAccess($db, $handler, $utils))->hasPassword($file);
$max_days = Uploady\FileAccess::maxDays($file_settings, $role->getMaxDays($_SESSION['user_role']));
$file_page = $utils->siteUrl('/download.php?file_id=' . urlencode($file->file_id));
$short_link = (new Uploady\ShortLinks($db, $utils))->getLink($file);

$band = [
    'title' => $file_data['filename'],
    'text' => '<span dir="ltr">' . $utils->html($file_data['filesize']) . '</span>',
    'back' => isset($_SESSION['loggedin']) ? ['/profile/my_files.php', $lang['general']['my_files']] : null,
    'actions' => '<a class="btn btn-default" href="' . $file_page . '">' . $lang['admin']['open_page'] . '</a>',
];

include_once 'components/header.php';
?>

<div class="sections">
    <?php if (in_array($_GET['msg'] ?? '', ['file_settings_saved', 'password_saved', 'password_removed', 'tags_saved'], true)) : ?>
        <?= $utils->alert($lang['general'][$_GET['msg']], 'success', 'check-circle') ?>
    <?php elseif (in_array($_GET['msg'] ?? '', ['password_length', 'tags_limit', 'csrf_error', 'expiry_too_long'], true)) : ?>
        <?= $utils->alert(str_replace('{days}', $max_days, $lang['general'][$_GET['msg']]), 'danger', 'x-circle') ?>
    <?php endif; ?>

    <section class="section">
        <div class="section-text">
            <h2><label for="file_link"><?= $lang['general']['share_file'] ?></label></h2>
            <p><?= $lang['general']['share_file_text'] ?></p>
        </div>
        <div class="panel panel-body">
            <div class="input-row">
                <input class="form-control" type="text" id="file_link" value="<?= $short_link ?>" readonly dir="ltr">
                <button class="btn btn-primary" type="button" data-copy-from="file_link" data-copied="<?= $lang['general']['copied'] ?>">
                    <i class="bi bi-copy me-1" aria-hidden="true"></i><span data-label><?= $lang['general']['copy_link'] ?></span>
                </button>
                <?php if ($can_share) : ?>
                    <button class="btn btn-default" type="button" <?= $share($short_link, $has_password ? '' : $file_data['filename']) ?>>
                        <i class="bi bi-share me-1" aria-hidden="true"></i><?= $lang['general']['share'] ?>
                    </button>
                <?php endif; ?>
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
                <?= Form::input('days', $lang['general']['delete_after_days'], (int) $file_settings['delete_at']['days'], ['type' => 'number', 'min' => $max_days ? 1 : 0, 'max' => $max_days ?: null, 'required' => true], $max_days ? str_replace('{days}', $max_days, $lang['general']['expiry_max']) : $lang['general']['zero_means_never']) ?>
                <?= Form::input('downloads', $lang['general']['delete_after_downloads'], (int) $file_settings['delete_at']['downloads'], ['type' => 'number', 'min' => 0, 'required' => true], $lang['general']['zero_means_unlimited']) ?>
            </div>
            <div class="panel-foot">
                <button class="btn btn-primary" type="submit"><?= $lang['admin']['save'] ?></button>
            </div>
        </form>
    </section>

    <section class="section">
        <div class="section-text">
            <h2><?= $lang['general']['password'] ?></h2>
            <p><?= $lang['general']['file_password_text'] ?></p>
        </div>
        <form class="panel" method="post" action="<?= $utils->siteUrl('/actions/update_file.php?action=password') ?>">
            <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
            <input type="hidden" name="file_id" value="<?= $utils->html($file->file_id) ?>">

            <div class="panel-body">
                <?= Form::password('password', $lang['general'][$has_password ? 'new_password' : 'password'], $password_texts, ['required' => true, 'minlength' => 6, 'maxlength' => 72, 'autocomplete' => 'new-password'], $has_password ? '<span class="tag tag-success"><i class="bi bi-lock" aria-hidden="true"></i>' . $lang['general']['has_password'] . '</span>' : '', $lang['general']['password_length']) ?>
            </div>
            <div class="panel-foot">
                <button class="btn btn-primary order-last" type="submit"><?= $lang['general'][$has_password ? 'change_password' : 'set_password'] ?></button>
                <?php if ($has_password) : ?>
                    <button class="btn btn-default" type="submit" name="remove" value="1" formnovalidate><?= $lang['general']['remove_password'] ?></button>
                <?php endif; ?>
            </div>
        </form>
    </section>

    <?php if ($data) : ?>
        <section class="section">
            <div class="section-text">
                <h2><?= $lang['general']['tags'] ?></h2>
                <p><?= $lang['general']['tags_text'] ?></p>
            </div>
            <form class="panel" method="post" action="<?= $utils->siteUrl('/actions/update_file.php?action=tags') ?>">
                <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                <input type="hidden" name="file_id" value="<?= $utils->html($file->file_id) ?>">

                <div class="panel-body">
                    <?= Form::input('tags', $lang['general']['tags'], implode(', ', Uploady\Tags::get($file)), ['maxlength' => 400, 'autocomplete' => 'off', 'dir' => 'auto'], $lang['general']['tags_help']) ?>
                    <?php $all_tags = (new Uploady\Tags($db))->getAll($file->user_id); ?>
                    <?php $tag_field = 'tags'; ?>
                    <?php include_once 'components/tag-suggestions.php'; ?>
                </div>
                <div class="panel-foot">
                    <button class="btn btn-primary" type="submit"><?= $lang['admin']['save'] ?></button>
                </div>
            </form>
        </section>
    <?php endif; ?>

    <?php if (($st['comments_status'] ?? 0) == 1) : ?>
        <section class="section">
            <div class="section-text">
                <h2><?= $lang['general']['comments'] ?></h2>
                <p><?= $lang['general']['comments_text'] ?></p>
            </div>
            <form class="panel" method="post" action="<?= $utils->siteUrl('/actions/update_file.php?action=comments') ?>">
                <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                <input type="hidden" name="file_id" value="<?= $utils->html($file->file_id) ?>">

                <div class="panel-body">
                    <?= Form::switch('comments', $lang['general']['allow_comments'], empty($file_settings['comments_off']), $lang['general']['allow_comments_help']) ?>
                </div>
                <div class="panel-foot">
                    <button class="btn btn-primary" type="submit"><?= $lang['admin']['save'] ?></button>
                </div>
            </form>
        </section>
    <?php endif; ?>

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
