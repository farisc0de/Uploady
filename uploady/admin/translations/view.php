<?php
include_once '../session.php';
include_once 'logic/view.php';

$page_title = $lang['admin']['page_translations'];
$page_text = $lang['admin']['page_translations_text'];
$page_actions = '<a class="btn btn-primary" href="' . $utils->siteUrl('/admin/translations/new.php') . '">'
    . '<i class="bi bi-plus-lg me-2" aria-hidden="true"></i>' . $lang['admin']['new_translation'] . '</a>';

include_once '../components/layout-header.php';
include_once APP_PATH . 'components/table-tools.php';
?>

<div class="panel" data-table>
    <?php if (!$page_translations) : ?>
        <?= $empty('translate', $lang['admin']['no_translations']) ?>
    <?php else : ?>
        <form method="post" action="<?= $utils->siteUrl('/admin/translations/actions/delete.php') ?>">
            <?= $utils->input('csrf', $_SESSION['csrf']); ?>
            <?= $selection_bar ?>

            <table class="table table-hover data-table">
                <thead>
                    <tr>
                        <?= $check_all ?>
                        <th scope="col"><?= $lang['admin']['page_name'] ?></th>
                        <th scope="col"><?= $lang['admin']['page'] ?></th>
                        <th scope="col"><?= $lang['admin']['language'] ?></th>
                        <th class="cell-actions" scope="col"><span class="visually-hidden"><?= $lang['general']['actions'] ?></span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($page_translations as $translation) : ?>
                        <?php $edit_url = $utils->siteUrl("/admin/translations/edit.php?id={$translation->id}"); ?>
                        <tr>
                            <?= $row_check('translations', $translation->id, $translation->title) ?>
                            <td><a class="cell-title" href="<?= $edit_url ?>"><?= $utils->html($translation->title) ?></a></td>
                            <td class="cell-detail" data-label="<?= $lang['admin']['page'] ?>"><?= $utils->html($slugs[$translation->page_id] ?? '') ?></td>
                            <td class="cell-detail" data-label="<?= $lang['admin']['language'] ?>"><?= $utils->html($language_names[$translation->language_id] ?? '') ?></td>
                            <?= $row_menu($translation->title, [[$edit_url, 'pencil', $lang['general']['edit']]], $translation->id) ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <?= $delete_dialog($lang['admin']['delete_translations'], $lang['admin']['cannot_undo']) ?>
        </form>
    <?php endif; ?>
</div>

<?php include_once '../components/layout-footer.php'; ?>
