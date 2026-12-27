<?php
// Short links also work for visitors who are not allowed to upload, so this is before
// the session is checked
if (isset($_GET['f'])) {
    require_once __DIR__ . '/config/config.php';

    $utils->redirect($utils->siteUrl('/download.php?file_id=' . urlencode(
        (string) (new Uploady\ShortLinks($db, $utils))->findFile($_GET['f'])
    )));
}

// The same for the links of upload requests
if (isset($_GET['r'])) {
    require_once __DIR__ . '/config/config.php';

    $utils->redirect($utils->siteUrl('/request.php?r=' . urlencode(is_string($_GET['r']) ? $_GET['r'] : '')));
}

include_once 'session.php';
include_once APP_PATH . 'logic/indexLogic.php';

$page_scripts = ['js/upload.js'];
$full_width = true;

include_once 'components/header.php';
?>

<script>
    const uploadTexts = <?= json_encode(array_intersect_key($lang['general'], array_flip([
                            'drop_files',
                            'file_is_too_large',
                            'file_type_is_not_allowed',
                            'upload_waiting',
                            'upload_checking',
                            'upload_failed',
                            'upload_reconnecting',
                            'storage_full',
                            'file_deleted_failed',
                        ])), JSON_HEX_TAG); ?>;
</script>

<div class="hero">
    <div class="site-width <?= $recent_files ? 'hero-user' : '' ?>">
        <div class="hero-text">
            <h1><?= $lang['general'][$is_logged_in ? 'upload_form_card_title' : 'welcome_title'] ?></h1>
            <p><?= $lang['general']['welcome_subtitle'] ?></p>
            <?php if (!$is_logged_in && $can_sign_up) : ?>
                <a class="btn btn-light btn-lg" href="<?= $utils->siteUrl('/signup.php') ?>"><?= $lang['general']['create_account'] ?></a>
            <?php endif; ?>
        </div>

    <section class="panel uploader" data-uploader data-url="<?= $utils->siteUrl('/actions/upload_file.php') ?>" <?= $is_database_ready ? 'data-part-url="' . $utils->siteUrl('/actions/upload_part.php') . '" data-part-size="' . Uploady\PartialUploads::partSize() . '"' : '' ?> data-delete-url="<?= $utils->siteUrl('/actions/delete_file.php') ?>" data-max-size="<?= $max_bytes ?>" data-free="<?= $storage['free'] ?? '' ?>" data-extensions="<?= implode(',', Uploady\FileTypes::extensions()) ?>">
        <?= $utils->input('csrf', $_SESSION['csrf']); ?>

        <form method="post" action="<?= $utils->siteUrl('/actions/upload_file.php') ?>" enctype="multipart/form-data">
            <input class="visually-hidden" type="file" id="file" name="file" multiple>
            <label class="drop-area" for="file">
                <i class="bi bi-cloud-arrow-up" aria-hidden="true"></i>
                <strong><?= $lang['general']['drop_files'] ?></strong>
                <span class="btn btn-primary"><?= $lang['general']['upload_select_title'] ?></span>
                <span class="text-secondary small"><?= str_replace('{size}', $utils->html($max_size), $lang['general']['upload_limit']) ?></span>
                <?php if ($max_days) : ?>
                    <span class="text-secondary small"><?= str_replace('{days}', $max_days, $lang['general']['files_deleted_after']) ?></span>
                <?php endif; ?>
            </label>
            <noscript><button class="btn btn-primary m-3" type="submit"><?= $lang['general']['upload_button_text'] ?></button></noscript>
        </form>

        <ul class="upload-list" data-list aria-live="polite"></ul>

        <div class="upload-foot">
            <button class="btn btn-default" type="button" data-copy-all data-copy="" data-copied="<?= $lang['general']['copied'] ?>" hidden>
                <i class="bi bi-link-45deg me-1" aria-hidden="true"></i><span data-label><?= $lang['general']['copy_all_links'] ?></span>
            </button>
            <?php if (isset($storage['free'])) : ?>
                <?php include_once 'components/storage-meter.php'; ?>
            <?php endif; ?>
            <a href="<?= $utils->siteUrl('/supported.php') ?>"><?= $lang['general']['supported_formats'] ?></a>
        </div>

        <template>
            <li class="upload" data-state="waiting">
                <span class="file-icon" data-icon aria-hidden="true"><i class="bi bi-file-earmark"></i></span>
                <div class="upload-text">
                    <span class="cell-title" data-name></span>
                    <a data-link target="_blank"></a>
                    <span class="text-secondary small number" data-status></span>
                    <progress max="100" value="0"></progress>
                </div>
                <div class="upload-actions">
                    <button class="btn btn-primary" type="button" data-copy="" data-copied="<?= $lang['general']['copied'] ?>">
                        <i class="bi bi-link-45deg me-1" aria-hidden="true"></i><span data-label><?= $lang['general']['copy_link'] ?></span>
                    </button>
                    <?php if ($can_share) : ?>
                        <button class="btn btn-icon" type="button" <?= $share('', '') ?> title="<?= $lang['general']['share'] ?>">
                            <i class="bi bi-share" aria-hidden="true"></i><span class="visually-hidden"><?= $lang['general']['share'] ?></span>
                        </button>
                    <?php endif; ?>
                    <a class="btn btn-icon" data-settings title="<?= $lang['general']['file_settings'] ?>">
                        <i class="bi bi-gear" aria-hidden="true"></i><span class="visually-hidden"><?= $lang['general']['file_settings'] ?></span>
                    </a>
                    <button class="btn btn-icon" type="button" data-delete title="<?= $lang['general']['delete'] ?>">
                        <i class="bi bi-trash" aria-hidden="true"></i><span class="visually-hidden"><?= $lang['general']['delete'] ?></span>
                    </button>
                    <button class="btn btn-default" type="button" data-retry><?= $lang['general']['try_again'] ?></button>
                    <button class="btn btn-icon" type="button" data-cancel title="<?= $lang['general']['cancel_upload'] ?>">
                        <i class="bi bi-x-lg" aria-hidden="true"></i><span class="visually-hidden"><?= $lang['general']['cancel_upload'] ?></span>
                    </button>
                    <button class="btn btn-icon" type="button" data-close title="<?= $lang['admin']['close'] ?>">
                        <i class="bi bi-x-lg" aria-hidden="true"></i><span class="visually-hidden"><?= $lang['admin']['close'] ?></span>
                    </button>
                </div>
            </li>
        </template>
    </section>

    </div>
</div>

<div class="site-width home-more">
    <?php if ($recent_files) : ?>
        <section class="panel">
            <div class="panel-bar justify-content-between">
                <h2 class="h6 mb-0"><?= $lang['general']['recent_uploads'] ?></h2>
                <a href="<?= $utils->siteUrl('/profile/my_files.php') ?>"><?= $lang['admin']['show_all'] ?></a>
            </div>
            <ul class="item-list">
                <?php foreach ($recent_files as $file) : ?>
                    <?php
                    $file_data = json_decode($file->file_data);
                    $file_page = $utils->siteUrl('/download.php?file_id=' . urlencode($file->file_id));
                    $short_link = $short_links->getLink($file);
                    ?>
                    <li>
                        <span class="file-icon" aria-hidden="true"><i class="bi bi-<?= $handler->getIcon($file_data->filename) ?>"></i></span>
                        <div class="item-text">
                            <a class="cell-title" href="<?= $file_page ?>"><?= $utils->html($file_data->filename) ?></a>
                            <div class="text-secondary number"><span dir="ltr"><?= $utils->html($file_data->filesize) ?></span></div>
                        </div>
                        <button class="btn btn-default" type="button" data-copy="<?= $short_link ?>" data-copied="<?= $lang['general']['copied'] ?>">
                            <i class="bi bi-link-45deg me-1" aria-hidden="true"></i><span data-label><?= $lang['general']['copy_link'] ?></span>
                        </button>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php else : ?>
        <ul class="features">
            <?php foreach (['expiry' => 'hourglass-split', 'preview' => 'play-btn', 'account' => 'folder2-open'] as $feature => $icon) : ?>
                <li>
                    <span class="feature-icon" aria-hidden="true"><i class="bi bi-<?= $icon ?>"></i></span>
                    <h2><?= $lang['features'][$feature] ?></h2>
                    <p><?= $lang['features']["{$feature}_desc"] ?></p>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</div>

<?php include_once 'components/footer.php'; ?>
