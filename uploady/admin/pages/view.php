<?php
include_once '../session.php';
include_once 'logic/viewLogic.php';

$page_title = $lang['admin']['pages'];
$page_text = $lang['admin']['pages_text'];
$page_actions = '<a class="btn btn-primary" href="' . $utils->siteUrl('/admin/pages/add.php') . '">'
    . '<i class="bi bi-plus-lg me-2" aria-hidden="true"></i>' . $lang['admin']['new_page'] . '</a>';

include_once '../components/layout-header.php';
include_once APP_PATH . 'components/table-tools.php';
?>

<div class="panel" data-table>
    <form method="post" action="<?= $utils->siteUrl('/admin/pages/actions/delete.php') ?>">
        <?= $utils->input('csrf', $_SESSION['csrf']); ?>
        <?= $selection_bar ?>

        <table class="table table-hover data-table">
            <thead>
                <tr>
                    <?= $check_all ?>
                    <th scope="col"><?= $lang['admin']['page'] ?></th>
                    <th scope="col"><?= $lang['admin']['languages'] ?></th>
                    <th scope="col"><?= $lang['admin']['in_menu_short'] ?></th>
                    <th scope="col"><?= $lang['admin']['created'] ?></th>
                    <th class="cell-actions" scope="col"><span class="visually-hidden"><?= $lang['general']['actions'] ?></span></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($pages as $p) : ?>
                    <?php $public_url = $utils->siteUrl('/page.php?s=' . urlencode(html_entity_decode($p->slug, ENT_QUOTES))); ?>
                    <tr>
                        <?= $row_check('slug', $p->slug, $p->slug, !$p->deletable) ?>
                        <td>
                            <a class="cell-title" href="<?= $public_url ?>" target="_blank"><?= $utils->html($p->slug) ?></a>
                            <?php if (!$p->deletable) : ?>
                                <span class="tag ms-1"><?= $lang['admin']['built_in'] ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="cell-detail" data-label="<?= $lang['admin']['languages'] ?>">
                            <div class="d-flex flex-wrap gap-1">
                                <?php foreach ($active_languages as $language) : ?>
                                    <?php $id = $translated[$p->id][$language->id] ?? null; ?>
                                    <?php if ($id) : ?>
                                        <a class="tag tag-success" href="<?= $utils->siteUrl("/admin/translations/edit.php?id={$id}") ?>" title="<?= $lang['general']['edit'] ?>: <?= $language->language ?>"><?= $language->language_code ?></a>
                                    <?php else : ?>
                                        <a class="tag" href="<?= $utils->siteUrl("/admin/translations/new.php?page={$p->id}&amp;language={$language->id}") ?>" title="<?= $lang['admin']['new_translation'] ?>: <?= $language->language ?>"><i class="bi bi-plus" aria-hidden="true"></i><?= $language->language_code ?></a>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </div>
                        </td>
                        <td class="cell-detail" data-label="<?= $lang['admin']['in_menu_short'] ?>"><?= empty($p->in_menu) ? '<span class="text-secondary">' . $lang['admin']['no'] . '</span>' : $lang['admin']['yes'] ?></td>
                        <td class="cell-detail number text-nowrap" data-label="<?= $lang['admin']['created'] ?>"><?= $date($p->created_at) ?></td>
                        <?= $row_menu($p->slug, [
                            [$public_url, 'box-arrow-up-right', $lang['admin']['open_page']],
                            [$utils->siteUrl("/admin/pages/edit.php?pageid={$p->id}"), 'gear', $lang['admin']['page_settings']],
                        ], $p->deletable ? $p->slug : null) ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <?= $delete_dialog($lang['admin']['delete_pages'], $lang['admin']['cannot_undo']) ?>
    </form>
</div>

<?php include_once '../components/layout-footer.php'; ?>
