<?php
include_once '../session.php';
include_once 'logic/viewLogic.php';

$page_title = $lang['admin']['roles'];
$page_text = $lang['admin']['roles_text'];
$page_actions = '<a class="btn btn-primary" href="' . $utils->siteUrl('/admin/roles/new.php') . '">'
    . '<i class="bi bi-plus-lg me-2" aria-hidden="true"></i>' . $lang['admin']['new_role'] . '</a>';

include_once '../components/layout-header.php';
include_once APP_PATH . 'components/table-tools.php';
?>

<div class="panel" data-table>
    <form method="post" action="<?= $utils->siteUrl('/admin/roles/actions/delete.php') ?>">
        <?= $utils->input('csrf', $_SESSION['csrf']); ?>
        <?= $selection_bar ?>

        <table class="table table-hover data-table">
            <thead>
                <tr>
                    <?= $check_all ?>
                    <th scope="col"><?= $lang['admin']['role'] ?></th>
                    <th scope="col"><?= $lang['admin']['size_limit'] ?></th>
                    <th scope="col"><?= $lang['admin']['storage_limit'] ?></th>
                    <th scope="col"><?= $lang['admin']['max_days'] ?></th>
                    <th scope="col"><?= $lang['admin']['users'] ?></th>
                    <th class="cell-actions" scope="col"><span class="visually-hidden"><?= $lang['general']['actions'] ?></span></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($roles as $r) : ?>
                    <?php
                    $can_delete = $role->canDelete($r);
                    $edit_url = $utils->siteUrl("/admin/roles/edit.php?id={$r->id}");
                    $users_url = $utils->siteUrl("/admin/users/view.php?role={$r->id}");
                    ?>
                    <tr>
                        <?= $row_check('roleid', $r->id, $r->title, !$can_delete) ?>
                        <td>
                            <a class="cell-title" href="<?= $edit_url ?>"><?= $utils->html($r->title) ?></a>
                            <?php if ($r->id <= 3) : ?>
                                <span class="tag ms-1"><?= $lang['admin']['built_in'] ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="cell-detail number" data-label="<?= $lang['admin']['size_limit'] ?>"><?= $ltr($r->size_limit) ?></td>
                        <td class="cell-detail number" data-label="<?= $lang['admin']['storage_limit'] ?>"><?= $ltr($r->storage_limit) ?: '<span class="text-secondary">' . $lang['admin']['no_limit'] . '</span>' ?><?= $r->id == 2 && $r->storage_limit !== '' ? ' <span class="text-secondary">(' . $lang['admin']['all_guests'] . ')</span>' : '' ?></td>
                        <td class="cell-detail number" data-label="<?= $lang['admin']['max_days'] ?>"><?= ($r->max_days ?? 0) ?: '<span class="text-secondary">' . $lang['admin']['no_limit'] . '</span>' ?></td>
                        <td class="cell-detail number" data-label="<?= $lang['admin']['users'] ?>">
                            <a href="<?= $users_url ?>"><?= $r->user_count ?></a>
                        </td>
                        <?= $row_menu($r->title, [
                            [$edit_url, 'pencil', $lang['general']['edit']],
                            [$users_url, 'people', $lang['admin']['show_users']],
                        ], $can_delete ? $r->id : null) ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <?= $delete_dialog($lang['admin']['delete_roles'], $lang['admin']['cannot_undo']) ?>
    </form>
</div>

<p class="text-secondary small mt-3"><?= $lang['admin']['roles_note'] ?></p>

<?php include_once '../components/layout-footer.php'; ?>
