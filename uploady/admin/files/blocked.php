<?php
include_once '../session.php';

$blocked = (new Uploady\BlockedFiles($db, $utils))->getAll();

$page_title = $lang['admin']['blocked_content'];
$page_text = $lang['admin']['blocked_content_text'];
$page_parent = ['/admin/files/view.php', $lang['admin']['files']];

include_once '../components/layout-header.php';
include_once APP_PATH . 'components/table-tools.php';
?>

<div class="panel">
    <?php if (!$blocked) : ?>
        <?= $empty('slash-circle', $lang['admin']['no_blocked']) ?>
    <?php else : ?>
        <form method="post" action="<?= $utils->siteUrl('/admin/files/actions/unblock.php') ?>">
            <?= $utils->input('csrf', $_SESSION['csrf']); ?>

            <table class="table table-hover data-table">
                <thead>
                    <tr>
                        <th scope="col"><?= $lang['admin']['file'] ?></th>
                        <th scope="col">SHA-256</th>
                        <th scope="col"><?= $lang['admin']['blocked_on'] ?></th>
                        <th class="cell-actions" scope="col"><span class="visually-hidden"><?= $lang['general']['actions'] ?></span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($blocked as $row) : ?>
                        <tr>
                            <td class="text-break fw-semibold"><?= $utils->html($row->filename) ?></td>
                            <td class="cell-detail" data-label="SHA-256"><code title="<?= $row->hash ?>"><?= substr($row->hash, 0, 16) ?>&hellip;</code></td>
                            <td class="cell-detail number text-nowrap" data-label="<?= $lang['admin']['blocked_on'] ?>"><?= $date($row->created_at) ?></td>
                            <td class="cell-actions">
                                <button class="btn btn-default" type="submit" name="hash" value="<?= $row->hash ?>"><?= $lang['admin']['unblock'] ?></button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </form>
    <?php endif; ?>
</div>

<?php include_once '../components/layout-footer.php'; ?>
