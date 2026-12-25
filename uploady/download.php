<?php
include_once 'session.php';
include_once APP_PATH . 'logic/downloadLogic.php';
include_once 'components/header.php';
?>

<?php if (!$file) : ?>
    <div class="notice panel">
        <i class="bi bi-file-earmark-x" aria-hidden="true"></i>
        <h1><?= $lang['general']['file_not_available'] ?></h1>
        <p><?= $lang['general']['file_not_available_msg'] ?></p>
        <a class="btn btn-default" href="<?= $utils->siteUrl('/index.php') ?>"><?= $lang['general']['back_to_home'] ?></a>
    </div>
<?php else : ?>
    <article class="download">
        <div class="panel">
            <?php if ($preview) : ?>
                <div class="file-preview file-preview-<?= $preview ?>">
                    <?php if ($preview === 'image') : ?>
                        <img src="<?= $utils->fileUrl($file->file_id) ?>" alt="<?= $utils->html($file_data->filename) ?>">
                    <?php elseif ($preview === 'video') : ?>
                        <video src="<?= $utils->fileUrl($file->file_id) ?>" controls preload="metadata"></video>
                    <?php else : ?>
                        <audio src="<?= $utils->fileUrl($file->file_id) ?>" controls preload="metadata"></audio>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <div class="download-main">
                <?php if ($preview !== 'image') : ?>
                    <span class="file-icon file-icon-lg" aria-hidden="true"><i class="bi bi-<?= $handler->getIcon($file_data->filename) ?>"></i></span>
                <?php endif; ?>
                <div class="download-name">
                    <h1><?= $utils->html($file_data->filename) ?></h1>
                    <span class="text-secondary number" dir="ltr"><?= $utils->html($file_data->filesize) ?></span>
                </div>
                <a class="btn btn-primary btn-lg" href="<?= $utils->fileUrl($file->file_id, true) ?>">
                    <i class="bi bi-download me-2" aria-hidden="true"></i><?= $lang['general']['download_button'] ?>
                </a>
            </div>

            <?php if ($settings->getSettingValue('sharethis_status')) : ?>
                <div class="panel-body border-top"><div class="sharethis-inline-share-buttons"></div></div>
            <?php endif; ?>
        </div>

        <aside>
            <?php if ($is_owner) : ?>
                <section class="panel panel-body">
                    <p class="fw-semibold mb-3"><?= $lang['general']['your_file'] ?></p>
                    <div class="d-grid gap-2">
                        <button class="btn btn-default" type="button" data-copy="<?= $utils->siteUrl('/download.php?file_id=' . urlencode($file->file_id)) ?>" data-copied="<?= $lang['general']['copied'] ?>">
                            <i class="bi bi-link-45deg me-1" aria-hidden="true"></i><span data-label><?= $lang['general']['copy_link'] ?></span>
                        </button>
                        <a class="btn btn-default" href="<?= $utils->siteUrl('/edit.php?file_id=' . urlencode($file->file_id)) ?>"><?= $lang['general']['file_settings'] ?></a>
                    </div>
                </section>
            <?php endif; ?>

            <section class="panel panel-body">
                <h2 class="h6"><?= $lang['general']['file_details'] ?></h2>
                <dl class="details">
                    <?php foreach ($details as $name => $value) : ?>
                        <div>
                            <dt><?= $name ?></dt>
                            <dd class="number"><bdi><?= $utils->html($value) ?></bdi></dd>
                        </div>
                    <?php endforeach; ?>
                </dl>
            </section>

            <section class="panel panel-body qr">
                <img src="<?= $qr_code ?>" alt="" width="96" height="96">
                <p class="mb-0"><?= $lang['general']['scan_to_download'] ?></p>
            </section>

            <a class="report-link" href="<?= $utils->siteUrl('/reportabuse.php?file_id=' . urlencode($file->file_id)) ?>">
                <i class="bi bi-flag me-1" aria-hidden="true"></i><?= $lang['general']['report_abuse'] ?>
            </a>
        </aside>
    </article>
<?php endif; ?>

<?php include_once 'components/footer.php'; ?>
