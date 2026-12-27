<?php
include_once '../session.php';
include_once 'logic/viewLogic.php';

$page_title = $lang['admin']['files'];
$page_text = $lang['admin']['files_text'];
$page_actions = '<a class="btn btn-default" href="' . $utils->siteUrl('/admin/files/blocked.php') . '">'
    . '<i class="bi bi-slash-circle me-2" aria-hidden="true"></i>' . $lang['admin']['blocked_content'] . '</a>';

$block_url = $utils->siteUrl('/admin/files/actions/block.php');
$selection_buttons = '<button class="btn btn-default" type="submit" name="block" value="" formaction="' . $block_url . '">'
    . '<i class="bi bi-slash-circle me-2" aria-hidden="true"></i>' . $lang['admin']['block'] . '</button>';

include_once '../components/layout-header.php';
include_once APP_PATH . 'components/table-tools.php';
?>

<div class="panel" data-table>
    <form class="panel-bar" method="get" role="search">
        <input type="hidden" name="sort" value="<?= $utils->html($filters['sort']) ?>">
        <input type="hidden" name="order" value="<?= $filters['order'] ?>">
        <?php if ($owner) : ?>
            <input type="hidden" name="user" value="<?= $owner->id ?>">
        <?php endif; ?>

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

        <div>
            <label class="visually-hidden" for="status"><?= $lang['admin']['status'] ?></label>
            <select class="form-select" id="status" name="status" data-auto-submit>
                <option value=""><?= $lang['admin']['all_statuses'] ?></option>
                <option value="blocked" <?= $filters['status'] === 'blocked' ? 'selected' : '' ?>><?= $lang['admin']['blocked'] ?></option>
                <option value="protected" <?= $filters['status'] === 'protected' ? 'selected' : '' ?>><?= $lang['general']['has_password'] ?></option>
            </select>
        </div>

        <?php if ($owner) : ?>
            <span class="tag tag-brand"><i class="bi bi-person" aria-hidden="true"></i><?= $utils->html($owner->username) ?></span>
        <?php endif; ?>

        <?php if ($filters['tag'] !== '') : ?>
            <input type="hidden" name="tag" value="<?= htmlspecialchars($filters['tag'], ENT_QUOTES, 'UTF-8') ?>">
            <span class="tag tag-brand"><i class="bi bi-tag" aria-hidden="true"></i><bdi><?= htmlspecialchars($filters['tag'], ENT_QUOTES, 'UTF-8') ?></bdi></span>
        <?php endif; ?>

        <?php foreach (array_filter(array_intersect_key($filters, ['country' => 1, 'from' => 1, 'to' => 1])) as $name => $value) : ?>
            <input type="hidden" name="<?= $name ?>" value="<?= $value ?>">
        <?php endforeach; ?>

        <?php if ($country_name !== null) : ?>
            <span class="tag tag-brand"><i class="bi bi-geo-alt" aria-hidden="true"></i><?= $utils->html($country_name) ?></span>
        <?php endif; ?>

        <?php if ($filters['from'] . $filters['to'] !== '') : ?>
            <span class="tag tag-brand"><i class="bi bi-calendar3" aria-hidden="true"></i><span dir="ltr"><?= implode(' – ', array_unique([$filters['from'] ?: '…', $filters['to'] ?: '…'])) ?></span></span>
        <?php endif; ?>

        <?php if ($has_filters) : ?>
            <a class="btn btn-default" href="view.php"><?= $lang['admin']['clear_filters'] ?></a>
        <?php endif; ?>
    </form>

    <?php if (!$files) : ?>
        <?= $empty('folder2-open', $lang['admin'][$has_filters ? 'no_files' : 'no_files_yet']) ?>
    <?php else : ?>
        <form method="post" action="<?= $utils->siteUrl('/admin/files/actions/delete.php') ?>">
            <?= $utils->input('csrf', $_SESSION['csrf']); ?>
            <?= $selection_bar ?>

            <table class="table table-hover data-table">
                <thead>
                    <tr>
                        <?= $check_all ?>
                        <?= $heading('name', $lang['admin']['file']) ?>
                        <?= $heading('owner', $lang['admin']['owner']) ?>
                        <?= $heading('downloads', $lang['general']['download_count']) ?>
                        <?= $heading('uploaded', $lang['admin']['uploaded']) ?>
                        <th class="cell-actions" scope="col"><span class="visually-hidden"><?= $lang['general']['actions'] ?></span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($files as $file) : ?>
                        <?php
                        $file_data = json_decode($file->file_data);
                        $file_name = $file_data->filename ?? $file->file_id;
                        $file_page = $utils->siteUrl('/download.php?file_id=' . urlencode($file->file_id));
                        ?>
                        <tr>
                            <?= $row_check('fileid', $file->file_id, $file_name) ?>
                            <td>
                                <div class="d-flex align-items-center gap-3">
                                    <span class="file-icon" aria-hidden="true"><i class="bi bi-<?= $upload->getIcon($file_name) ?>"></i></span>
                                    <div class="text-break">
                                        <a class="cell-title" href="<?= $file_page ?>" target="_blank"><?= $utils->html($file_name) ?></a><?= $file_tags($file) ?>
                                        <div class="text-secondary number"><?= $ltr($file_data->filesize ?? '') ?><?= $comment_link($file, $file_page) ?></div>
                                        <?php if (Uploady\Tags::get($file)) : ?>
                                            <div class="tag-list"><?= $tag_links($file) ?></div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>
                            <td class="cell-detail" data-label="<?= $lang['admin']['owner'] ?>">
                                <?php if ($file->owner_id) : ?>
                                    <a class="link-body-emphasis" href="<?= $utils->siteUrl("/admin/users/edit.php?id={$file->owner_id}") ?>"><?= $utils->html($file->owner) ?></a>
                                <?php else : ?>
                                    <span class="text-secondary"><?= $lang['admin']['guest'] ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="cell-detail number" data-label="<?= $lang['general']['download_count'] ?>"><?= (int) $file->downloads ?></td>
                            <td class="cell-detail number text-nowrap" data-label="<?= $lang['admin']['uploaded'] ?>"><?= $date($file->uploaded_at) ?></td>
                            <?= $row_menu($file_name, [
                                [$file_page, 'box-arrow-up-right', $lang['admin']['open_page']],
                                [$utils->fileUrl($file->file_id, true), 'download', $lang['general']['download']],
                            ], $file->file_id, '', sprintf(
                                '<li><button class="dropdown-item" type="submit" name="%s" value="%s" formaction="%s"><i class="bi bi-%s" aria-hidden="true"></i>%s</button></li>',
                                $file->is_banned ? 'unblock' : 'block',
                                $utils->html($file->file_id),
                                $block_url,
                                $file->is_banned ? 'check-circle' : 'slash-circle',
                                $lang['admin'][$file->is_banned ? 'unblock' : 'block']
                            )) ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <?= $delete_dialog($lang['admin']['delete_files'], $lang['admin']['delete_files_text']) ?>
        </form>

        <?php include_once APP_PATH . 'components/pagination.php'; ?>
    <?php endif; ?>
</div>

<?php include_once '../components/layout-footer.php'; ?>
