<?php
include_once '../session.php';
include_once 'logic/viewLogic.php';

$page_title = $lang['admin']['languages'];
$page_text = $lang['admin']['languages_text'];

include_once '../components/layout-header.php';
include_once APP_PATH . 'components/table-tools.php';
?>

<div class="panel">
    <form class="panel-bar" method="get" role="search">
        <div class="search flex-grow-1">
            <i class="bi bi-search" aria-hidden="true"></i>
            <label class="visually-hidden" for="search"><?= $lang['admin']['search_languages'] ?></label>
            <input class="form-control" type="search" id="search" name="search" placeholder="<?= $lang['admin']['search_languages'] ?>" value="<?= $utils->html($search) ?>">
        </div>

        <?php if ($search !== '') : ?>
            <a class="btn btn-default" href="view.php"><?= $lang['admin']['clear_filters'] ?></a>
        <?php endif; ?>
    </form>

    <?php if (!$languages) : ?>
        <?= $empty('globe2', $lang['admin']['no_languages']) ?>
    <?php else : ?>
        <table class="table table-hover data-table">
            <thead>
                <tr>
                    <th scope="col"><?= $lang['admin']['language'] ?></th>
                    <th scope="col"><?= $lang['admin']['language_code'] ?></th>
                    <th scope="col"><?= $lang['admin']['status'] ?></th>
                    <th class="cell-actions" scope="col"><span class="visually-hidden"><?= $lang['general']['actions'] ?></span></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($languages as $row) : ?>
                    <?php
                    $edit_url = $utils->siteUrl("/admin/languages/edit.php?lang={$row->language_code}");
                    ?>
                    <tr>
                        <td>
                            <?php if ($row->is_active) : ?>
                                <a class="cell-title" href="<?= $edit_url ?>"><?= $utils->html($row->language) ?></a>
                            <?php else : ?>
                                <?= $utils->html($row->language) ?>
                            <?php endif; ?>
                        </td>
                        <td class="cell-detail" data-label="<?= $lang['admin']['language_code'] ?>"><?= $row->language_code ?></td>
                        <td class="cell-detail" data-label="<?= $lang['admin']['status'] ?>">
                            <span class="tag <?= $row->is_active ? 'tag-success' : '' ?>"><?= $lang['admin'][$row->is_active ? 'on' : 'off'] ?></span>
                        </td>
                        <td class="cell-actions">
                            <?php if ($row->language_code !== 'en' || !$row->is_active) : ?>
                                <form class="d-inline" method="post" action="<?= $utils->siteUrl('/admin/languages/actions/changeStatus.php') ?>">
                                    <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                                    <input type="hidden" name="lang" value="<?= $row->language_code ?>">
                                    <button class="btn btn-default" type="submit" name="status" value="<?= $row->is_active ? 'inactive' : 'active' ?>"><?= $lang['admin'][$row->is_active ? 'disable' : 'enable'] ?></button>
                                </form>
                            <?php endif; ?>
                            <?php if ($row->is_active) : ?>
                                <a class="btn btn-default" href="<?= $edit_url ?>"><?= $lang['general']['edit'] ?></a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<?php include_once '../components/layout-footer.php'; ?>
