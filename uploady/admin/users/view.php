<?php
include_once '../session.php';
include_once 'logic/viewLogic.php';

$page_title = $lang['admin']['users'];
$page_text = $lang['admin']['users_text'];
$page_actions = '<a class="btn btn-primary" href="' . $utils->siteUrl('/admin/users/new.php') . '">'
    . '<i class="bi bi-plus-lg me-2" aria-hidden="true"></i>' . $lang['admin']['new_user'] . '</a>';

include_once '../components/layout-header.php';

// A heading that sorts the table
$heading = function ($column, $text) use ($filters, $page_url) {
    $is_sorted = $filters['sort'] === $column;
    $order = $is_sorted && $filters['order'] === 'asc' ? 'desc' : 'asc';

    return sprintf(
        '<th scope="col" %s><a href="%s">%s%s</a></th>',
        $is_sorted ? 'aria-sort="' . ($filters['order'] === 'asc' ? 'ascending' : 'descending') . '"' : '',
        $page_url(['sort' => $column, 'order' => $order, 'page' => 1]),
        $text,
        $is_sorted ? ' <i class="bi bi-arrow-' . ($filters['order'] === 'asc' ? 'up' : 'down') . '" aria-hidden="true"></i>' : ''
    );
};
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
        <div class="empty">
            <i class="bi bi-people" aria-hidden="true"></i>
            <?= $lang['admin']['no_users'] ?>
        </div>
    <?php else : ?>
        <form method="post" action="<?= $utils->siteUrl('/admin/users/actions/delete.php') ?>">
            <?= $utils->input('csrf', $_SESSION['csrf']); ?>

            <div class="panel-bar justify-content-between" data-selection hidden>
                <span><strong class="number" data-count>0</strong> <?= $lang['admin']['selected'] ?></span>
                <button class="btn btn-danger" type="button" data-bs-toggle="modal" data-bs-target="#delete-users">
                    <i class="bi bi-trash me-2" aria-hidden="true"></i><?= $lang['general']['delete'] ?>
                </button>
            </div>

            <table class="table table-hover data-table">
                <thead>
                    <tr>
                        <th class="cell-check" scope="col">
                            <input class="form-check-input check-all" type="checkbox" id="check-all">
                            <label class="visually-hidden" for="check-all"><?= $lang['general']['select_all'] ?></label>
                        </th>
                        <?= $heading('username', $lang['admin']['user']) ?>
                        <?= $heading('role', $lang['admin']['role']) ?>
                        <?= $heading('status', $lang['admin']['status']) ?>
                        <th scope="col"><?= $lang['admin']['two_factor'] ?></th>
                        <?= $heading('files', $lang['admin']['files']) ?>
                        <th class="cell-actions" scope="col"><span class="visually-hidden"><?= $lang['general']['actions'] ?></span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $u) : ?>
                        <?php
                        $name = $utils->html($u->username);
                        $is_own = $u->id == $data->id;
                        [$status, $color] = match (true) {
                            (bool) $u->is_active => ['active', 'success'],
                            (bool) $u->activation_hash => ['pending', 'warning'],
                            default => ['deactivated', ''],
                        };
                        ?>
                        <tr>
                            <td class="cell-check">
                                <input class="form-check-input row-check" type="checkbox" id="user_<?= $u->id ?>" name="userid[]" value="<?= $u->id ?>" <?= $is_own ? 'disabled' : '' ?>>
                                <label class="visually-hidden" for="user_<?= $u->id ?>"><?= $name ?></label>
                            </td>
                            <td>
                                <div class="d-flex align-items-center gap-3">
                                    <span class="avatar" aria-hidden="true"><?= $utils->html(mb_substr(html_entity_decode($u->username, ENT_QUOTES), 0, 1)) ?></span>
                                    <div class="text-break">
                                        <a class="fw-semibold link-body-emphasis text-decoration-none" href="<?= $utils->siteUrl("/admin/users/edit.php?id={$u->id}") ?>"><?= $name ?></a>
                                        <?php if ($is_own) : ?>
                                            <span class="tag tag-brand ms-1"><?= $lang['admin']['you'] ?></span>
                                        <?php endif; ?>
                                        <div class="text-secondary"><?= $utils->html($u->email) ?></div>
                                    </div>
                                </div>
                            </td>
                            <td class="cell-detail" data-label="<?= $lang['admin']['role'] ?>"><?= $utils->html($u->role_title) ?></td>
                            <td class="cell-detail" data-label="<?= $lang['admin']['status'] ?>">
                                <span class="tag <?= $color ? "tag-{$color}" : '' ?>"><?= $lang['admin']["status_{$status}"] ?></span>
                            </td>
                            <td class="cell-detail" data-label="<?= $lang['admin']['two_factor'] ?>">
                                <?php if ($u->otp_status) : ?>
                                    <span><i class="bi bi-shield-check me-1" aria-hidden="true"></i><?= $lang['admin']['on'] ?></span>
                                <?php else : ?>
                                    <span class="text-secondary"><?= $lang['admin']['off'] ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="cell-detail number" data-label="<?= $lang['admin']['files'] ?>"><?= $u->file_count ?></td>
                            <td class="cell-actions">
                                <div class="dropdown">
                                    <button class="btn btn-icon" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                        <i class="bi bi-three-dots" aria-hidden="true"></i>
                                        <span class="visually-hidden"><?= $lang['general']['actions'] ?>: <?= $name ?></span>
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end">
                                        <li><a class="dropdown-item" href="<?= $utils->siteUrl("/admin/users/edit.php?id={$u->id}") ?>"><i class="bi bi-pencil" aria-hidden="true"></i><?= $lang['general']['edit'] ?></a></li>
                                        <?php if (!$is_own) : ?>
                                            <li><button class="dropdown-item text-danger" type="button" data-only="<?= $u->id ?>" data-bs-toggle="modal" data-bs-target="#delete-users"><i class="bi bi-trash" aria-hidden="true"></i><?= $lang['general']['delete'] ?></button></li>
                                        <?php endif; ?>
                                    </ul>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <div class="modal fade" id="delete-users" tabindex="-1" aria-labelledby="delete-users-title" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-body p-4">
                            <h2 class="h5" id="delete-users-title"><?= $lang['admin']['delete_users'] ?></h2>
                            <p class="mb-0 text-secondary"><?= $lang['admin']['delete_users_text'] ?></p>
                        </div>
                        <div class="modal-footer">
                            <button class="btn btn-default" type="button" data-bs-dismiss="modal"><?= $lang['admin']['cancel'] ?></button>
                            <button class="btn btn-danger" type="submit"><?= $lang['general']['delete'] ?></button>
                        </div>
                    </div>
                </div>
            </div>
        </form>

        <?php include '../components/pagination.php'; ?>
    <?php endif; ?>
</div>

<?php include_once '../components/layout-footer.php'; ?>
