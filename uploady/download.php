<?php
include_once 'session.php';
include_once APP_PATH . 'logic/downloadLogic.php';

use Uploady\Form;

include_once 'components/header.php';
?>

<?php if (!$file) : ?>
    <div class="notice panel">
        <span class="notice-icon" aria-hidden="true"><i class="bi bi-<?= $is_own_blocked ? 'slash-circle' : 'file-earmark-x' ?>"></i></span>
        <h1><?= $title ?></h1>
        <p><?= $lang['general'][$is_own_blocked ? 'file_blocked_text' : 'file_not_available_msg'] ?></p>
        <a class="btn btn-primary" href="<?= $utils->siteUrl('/index.php') ?>"><?= $lang['general']['back_to_home'] ?></a>
    </div>
<?php elseif ($is_locked) : ?>
    <div class="notice panel">
        <span class="notice-icon" aria-hidden="true"><i class="bi bi-lock"></i></span>
        <h1><?= $title ?></h1>
        <p><?= $lang['general']['file_locked_text'] ?></p>

        <?php if (isset($error)) : ?>
            <?= $utils->alert($error, 'danger', 'x-circle') ?>
        <?php endif; ?>

        <form class="notice-form" method="post">
            <?= $utils->input('csrf', $_SESSION['csrf']); ?>
            <?= Form::password('password', $lang['general']['password'], $password_texts, ['required' => true, 'autocomplete' => 'off', 'autofocus' => true]) ?>
            <button class="btn btn-primary btn-lg w-100" type="submit"><?= $lang['general']['unlock'] ?></button>
        </form>
    </div>
<?php else : ?>
    <?php if ($access->isBlocked($file)) : ?>
        <?= $utils->alert($lang['general']['file_blocked'], 'warning', 'slash-circle') ?>
    <?php endif; ?>

    <article class="download panel <?= $preview === 'pdf' ? 'download-wide' : '' ?>">
        <div class="download-body">
            <div class="download-view <?= $preview ? "file-preview file-preview-{$preview}" : '' ?>" <?= $preview === 'pdf' ? 'data-pdf="' . $utils->fileUrl($file->file_id) . '" data-title="' . $utils->html($file_data->filename) . '"' : '' ?>>
                <?php if ($preview === 'image') : ?>
                    <img src="<?= $utils->fileUrl($file->file_id) ?>" alt="<?= $utils->html($file_data->filename) ?>">
                <?php elseif ($preview === 'video') : ?>
                    <video src="<?= $utils->fileUrl($file->file_id) ?>" controls preload="metadata"></video>
                <?php else : ?>
                    <div class="file-tile" aria-hidden="true">
                        <i class="bi bi-<?= $handler->getIcon($file_data->filename) ?>"></i>
                        <?php if ($extension !== '') : ?>
                            <span><?= $utils->html($extension) ?></span>
                        <?php endif; ?>
                    </div>
                    <?php if ($preview === 'pdf') : ?>
                        <a class="btn btn-default" href="<?= $utils->fileUrl($file->file_id) ?>" target="_blank">
                            <i class="bi bi-box-arrow-up-right me-2" aria-hidden="true"></i><?= $lang['general']['open_in_browser'] ?>
                        </a>
                    <?php endif; ?>
                    <?php if ($preview === 'audio') : ?>
                        <audio src="<?= $utils->fileUrl($file->file_id) ?>" controls preload="metadata"></audio>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <div class="download-info">
                <h1><?= $utils->html($file_data->filename) ?></h1>
                <p class="text-secondary number mb-0">
                    <span dir="ltr"><?= $utils->html($file_data->filesize) ?></span>
                    <?php if ($access->hasPassword($file)) : ?>
                        <span class="tag ms-2"><i class="bi bi-lock" aria-hidden="true"></i><?= $lang['general']['has_password'] ?></span>
                    <?php endif; ?>
                </p>

                <div class="d-grid gap-2">
                    <a class="btn btn-primary btn-lg" href="<?= $utils->fileUrl($file->file_id, true) ?>">
                        <i class="bi bi-download me-2" aria-hidden="true"></i><?= $lang['general']['download_button'] ?>
                    </a>
                    <div class="download-actions">
                        <button class="btn btn-default" type="button" data-copy="<?= $short_link ?>" data-copied="<?= $lang['general']['copied'] ?>">
                            <i class="bi bi-link-45deg me-1" aria-hidden="true"></i><span data-label><?= $lang['general']['copy_link'] ?></span>
                        </button>
                        <?php if ($can_share) : ?>
                            <button class="btn btn-default" type="button" <?= $share($short_link, $access->hasPassword($file) ? '' : $file_data->filename) ?>>
                                <i class="bi bi-share me-1" aria-hidden="true"></i><?= $lang['general']['share'] ?>
                            </button>
                        <?php endif; ?>
                        <?php if ($is_owner) : ?>
                            <a class="btn btn-default" href="<?= $utils->siteUrl('/edit.php?file_id=' . urlencode($file->file_id)) ?>">
                                <i class="bi bi-gear me-1" aria-hidden="true"></i><?= $lang['general']['file_settings'] ?>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>

                <dl class="details">
                    <?php foreach ($details as $name => $value) : ?>
                        <div>
                            <dt><?= $name ?></dt>
                            <dd class="number"><bdi><?= $utils->html($value) ?></bdi></dd>
                        </div>
                    <?php endforeach; ?>
                </dl>

                <div class="qr">
                    <img src="<?= $qr_code ?>" alt="" width="84" height="84">
                    <span><?= $lang['general']['scan_to_download'] ?></span>
                </div>
            </div>
        </div>

        <div class="download-foot">
            <?php if (!empty($file_data->hash)) : ?>
                <span class="checksum">SHA-256 <code title="<?= $utils->html($file_data->hash) ?>"><?= $utils->html($file_data->hash) ?></code></span>
            <?php endif; ?>
            <a href="<?= $utils->siteUrl('/reportabuse.php?file_id=' . urlencode($file->file_id)) ?>">
                <i class="bi bi-flag me-1" aria-hidden="true"></i><?= $lang['general']['report_abuse'] ?>
            </a>
        </div>
    </article>

    <?php if (Uploady\Comments::isEnabled($file, $st)) : ?>
        <?php $comments = new Uploady\Comments($db); ?>
        <?php include_once 'components/comments.php'; ?>
    <?php endif; ?>

    <?php if (!$is_logged_in) : ?>
        <p class="after-panel"><?= $lang['general']['share_own_file'] ?> <a href="<?= $utils->siteUrl('/index.php') ?>"><?= $lang['general']['upload_form_card_title'] ?></a></p>
    <?php endif; ?>
<?php endif; ?>

<?php include_once 'components/footer.php'; ?>
