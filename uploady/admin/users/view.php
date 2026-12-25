<?php
include_once '../session.php';
include_once 'logic/viewLogic.php';

$page_title = $lang['admin']['users'];
$page_text = $lang['admin']['users_text'];
$page_actions = '<a class="btn btn-primary" href="' . $utils->siteUrl('/admin/users/new.php') . '">'
    . '<i class="bi bi-plus-lg me-2" aria-hidden="true"></i>' . $lang['admin']['new_user'] . '</a>';

include_once '../components/layout-header.php';
include_once APP_PATH . 'components/table-tools.php';
?>

<div class="panel" data-table>
    <form class="panel-bar" method="get" role="search">
        <input type="hidden" name="sort" value="<?= $utils->html($filters['sort']) ?>">
        <input type="hidden" name="order" value="<?= $filters['order'] ?>">

        <div class="search flex-grow-1">
            <i class="bi bi-search" aria-hidden="true"></i>
            <label class="visually-hidden" for="search"><?= $lang['admin']['search_users'] ?></label>
            <input class="form-control" type="search" id="search" name="search" placeholder="<?= $lang['admin']['search_users'] ?>" value="<?= $utils->html($filters['search']) ?>">
        </div>

        <div>
            <label class="visually-hidden" for="role"><?= $lang['admin']['role'] ?></label>
            <select class="form-select" id="role" name="role" data-auto-submit>
                <option value=""><?= $lang['admin']['all_roles'] ?></option>
                <?php foreach ($roles as $option) : ?>
                    <option value="<?= $option->id ?>" <?= $filters['role'] === (int) $option->id ? 'selected' : '' ?>><?= $utils->html($option->title) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div>
            <label class="visually-hidden" for="status"><?= $lang['admin']['status'] ?></label>
            <select class="form-select" id="status" name="status" data-auto-submit>
                <option value=""><?= $lang['admin']['all_statuses'] ?></option>
                <?php foreach (['active', 'pending', 'deactivated'] as $option) : ?>
                    <option value="<?= $option ?>" <?= $filters['status'] === $option ? 'selected' : '' ?>><?= $lang['admin']["status_{$option}"] ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <?php if ($has_filters) : ?>
            <a class="btn btn-default" href="view.php"><?= $lang['admin']['clear_filters'] ?></a>
        <?php endif; ?>
    </form>

    <?php if (!$users) : ?>
        <?= $empty('people', $lang['admin']['no_users']) ?>
    <?php else : ?>
        <form method="post" action="<?= $utils->siteUrl('/admin/users/actions/delete.php') ?>">
            <?= $utils->input('csrf', $_SESSION['csrf']); ?>
            <?= $selection_bar ?>

            <table class="table table-hover data-table">
                <thead>
                    <tr>
                        <?= $check_all ?>
                        <?= $heading('username', $lang['admin']['user']) ?>
                        <?= $heading('role', $lang['admin']['role']) ?>
                        <?= $heading('status', $lang['admin']['status']) ?>
                        <th scope="col"><?= $lang['admin']['two_factor'] ?></th>
                        <?= $heading('files', $lang['admin']['files']) ?>
                        <?= $heading('storage', $lang['admin']['storage']) ?>
                        <th class="cell-actions" scope="col"><span class="visually-hidden"><?= $lang['general']['actions'] ?></span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $u) : ?>
                        <?php
                        $is_own = $u->id == $data->id;
                        $edit_url = $utils->siteUrl("/admin/users/edit.php?id={$u->id}");
                        $files_url = $utils->siteUrl("/admin/files/view.php?user={$u->id}");
                        [$status, $color] = $user->getStatus($u);
                        ?>
                        <tr>
                            <?= $row_check('userid', $u->id, $u->username, $is_own) ?>
                            <td>
                                <div class="d-flex align-items-center gap-3">
                                    <span class="avatar" aria-hidden="true"><?= $utils->html(mb_substr(html_entity_decode($u->username, ENT_QUOTES), 0, 1)) ?></span>
                                    <div class="text-break">
                                        <a class="cell-title" href="<?= $edit_url ?>"><?= $utils->html($u->username) ?></a>
                                        <?php if ($is_own) : ?>
                                            <span class="tag tag-brand ms-1"><?= $lang['admin']['you'] ?></span>
                                        <?php endif; ?>
                                        <div class="text-secondary"><?= $utils->html($u->email) ?></div>
                                    </div>
                                </div>
                            </td>
                            <td class="cell-detail" data-label="<?= $lang['admin']['role'] ?>"><?= $utils->html($u->role_title) ?></td>
                            <td class="cell-detail" data-label="<?= $lang['admin']['status'] ?>">
                                <span class="tag <?= $color ?>"><?= $lang['admin']["status_{$status}"] ?></span>
                            </td>
                            <td class="cell-detail" data-label="<?= $lang['admin']['two_factor'] ?>">
                                <?php if ($u->otp_status) : ?>
                                    <span><i class="bi bi-shield-check me-1" aria-hidden="true"></i><?= $lang['admin']['on'] ?></span>
                                <?php else : ?>
                                    <span class="text-secondary"><?= $lang['admin']['off'] ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="cell-detail number" data-label="<?= $lang['admin']['files'] ?>">
                                <?php if ($u->file_count) : ?>
                                    <a href="<?= $files_url ?>"><?= $u->file_count ?></a>
                                <?php else : ?>
                                    <span class="text-secondary">0</span>
                                <?php endif; ?>
                            </td>
                            <?php $storage_limit = Uploady\Storage::toBytes($u->storage_limit); ?>
                            <td class="cell-detail number text-nowrap" data-label="<?= $lang['admin']['storage'] ?>">
                                <span class="<?= $storage_limit && $u->storage >= $storage_limit * 0.9 ? 'text-danger' : ($u->storage ? '' : 'text-secondary') ?>"><?= $ltr(Uploady\FileTypes::sizeText($u->storage) . ($storage_limit ? ' / ' . Uploady\FileTypes::sizeText($storage_limit) : '')) ?></span>
                            </td>
                            <?= $row_menu($u->username, [
                                [$edit_url, 'pencil', $lang['general']['edit']],
                                [$files_url, 'folder2', $lang['admin']['show_files']],
                            ], $is_own ? null : $u->id) ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <?= $delete_dialog($lang['admin']['delete_users'], $lang['admin']['delete_users_text']) ?>
        </form>

        <?php include_once APP_PATH . 'components/pagination.php'; ?>
    <?php endif; ?>
</div>

<?php include_once '../components/layout-footer.php'; ?>
