<?php
include_once '../session.php';
include_once 'logic/myFilesLogic.php';

$band = [
    'title' => $lang['general']['my_files_title'],
    'actions' => '<a class="btn btn-primary" href="' . $utils->siteUrl('/index.php') . '"><i class="bi bi-cloud-arrow-up me-2" aria-hidden="true"></i>'
        . $lang['general']['upload_form_card_title'] . '</a>',
];

include_once APP_PATH . 'components/header.php';
include_once APP_PATH . 'components/table-tools.php';
?>

<?php if (($_GET['msg'] ?? '') === 'file_deleted') : ?>
    <?= $utils->alert($lang['general']['delete_files_success'], 'success', 'check-circle') ?>
<?php elseif (($_GET['msg'] ?? '') === 'csrf') : ?>
    <?= $utils->alert($lang['general']['csrf_error'], 'danger', 'x-circle') ?>
<?php endif; ?>

<?php if ($files || $has_filters) : ?>
    <?php include_once APP_PATH . 'components/storage-meter.php'; ?>
<?php endif; ?>

<div class="panel" data-table>
    <?php if ($files || $has_filters) : ?>
        <form class="panel-bar" method="get" role="search">
            <input type="hidden" name="sort" value="<?= $utils->html($filters['sort']) ?>">
            <input type="hidden" name="order" value="<?= $filters['order'] ?>">

            <div class="search flex-grow-1">
                <i class="bi bi-search" aria-hidden="true"></i>
                <label class="visually-hidden" for="search"><?= $lang['admin']['search_files'] ?></label>
                <input class="form-control" type="search" id="search" name="search" placeholder="<?= $lang['admin']['search_files'] ?>" value="<?= $utils->html($filters['search']) ?>">
            </div>

            <div>
                <label class="visually-hidden" for="type"><?= $lang['general']['file_type'] ?></label>
                <select class="form-select" id="type" name="type" data-auto-submit>
                    <option value=""><?= $lang['admin']['all_types'] ?></option>
                    <?php foreach (['image', 'video', 'audio', 'document', 'archive'] as $option) : ?>
                        <option value="<?= $option ?>" <?= $filters['type'] === $option ? 'selected' : '' ?>><?= $lang['admin']["type_{$option}"] ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <?php if ($has_filters) : ?>
                <a class="btn btn-default" href="my_files.php"><?= $lang['admin']['clear_filters'] ?></a>
            <?php endif; ?>
        </form>
    <?php endif; ?>

    <?php if (!$files && $has_filters) : ?>
        <?= $empty('folder2-open', $lang['admin']['no_files']) ?>
    <?php elseif (!$files) : ?>
        <?= $empty('cloud-arrow-up', $lang['general']['upload_first']) ?>
    <?php else : ?>
        <form method="post" action="<?= $utils->siteUrl('/profile/actions/delete.php') ?>">
            <?= $utils->input('csrf', $_SESSION['csrf']); ?>
            <?= $selection_bar ?>

            <table class="table table-hover data-table">
                <thead>
                    <tr>
                        <?= $check_all ?>
                        <?= $heading('name', $lang['admin']['file']) ?>
                        <?= $heading('downloads', $lang['general']['download_count']) ?>
                        <th scope="col"><?= $lang['general']['expires'] ?></th>
                        <?= $heading('uploaded', $lang['admin']['uploaded']) ?>
                        <th class="cell-actions" scope="col"><span class="visually-hidden"><?= $lang['general']['actions'] ?></span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($files as $file) : ?>
                        <?php
                        $file_data = json_decode($file->file_data);
                        $file_name = $file_data->filename;
                        $file_page = $utils->siteUrl('/download.php?file_id=' . urlencode($file->file_id));
                        $max_downloads = $access->maxDownloads($file);
                        $short_link = $short_links->getLink($file);
                        $share_item = $can_share && !$file->is_banned
                            ? '<li><button class="dropdown-item" type="button" ' . $share($short_link, $access->hasPassword($file) ? '' : $file_name)
                                . '><i class="bi bi-share" aria-hidden="true"></i>' . $lang['general']['share'] . '</button></li>'
                            : '';
                        ?>
                        <tr>
                            <?= $row_check('fileid', $file->file_id, $file_name) ?>
                            <td>
                                <div class="d-flex align-items-center gap-3">
                                    <span class="file-icon" aria-hidden="true"><i class="bi bi-<?= $upload->getIcon($file_name) ?>"></i></span>
                                    <div class="text-break">
                                        <a class="cell-title" href="<?= $file_page ?>"><?= $utils->html($file_name) ?></a><?= $file_tags($file) ?>
                                        <div class="text-secondary number"><?= $ltr($file_data->filesize ?? '') ?></div>
                                    </div>
                                </div>
                            </td>
                            <td class="cell-detail number" data-label="<?= $lang['general']['download_count'] ?>"><?= $ltr((int) $file->downloads . ($max_downloads ? " / {$max_downloads}" : '')) ?></td>
                            <td class="cell-detail number text-nowrap" data-label="<?= $lang['general']['expires'] ?>">
                                <?= $ltr($access->expiryDate($file)) ?: '<span class="text-secondary">' . $lang['general']['never'] . '</span>' ?>
                            </td>
                            <td class="cell-detail number text-nowrap" data-label="<?= $lang['admin']['uploaded'] ?>"><?= $date($file->uploaded_at) ?></td>
                            <?= $row_menu($file_name, [
                                [$file_page, 'box-arrow-up-right', $lang['admin']['open_page']],
                                [$utils->siteUrl('/edit.php?file_id=' . urlencode($file->file_id)), 'gear', $lang['general']['file_settings']],
                                [$utils->fileUrl($file->file_id, true), 'download', $lang['general']['download']],
                            ], $file->file_id, '<button class="btn btn-default" type="button" data-copy="' . $short_link . '" data-copied="' . $lang['general']['copied'] . '"><i class="bi bi-link-45deg me-1" aria-hidden="true"></i><span data-label>' . $lang['general']['copy_link'] . '</span></button>', $share_item) ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <?= $delete_dialog($lang['admin']['delete_files'], $lang['admin']['delete_files_text']) ?>
        </form>

        <?php include_once APP_PATH . 'components/pagination.php'; ?>
    <?php endif; ?>
</div>

<?php include_once APP_PATH . 'components/footer.php'; ?>
