<?php
include_once '../session.php';
include_once 'logic/viewLogic.php';

$page_title = $lang['admin']['reports'];
$page_text = $lang['admin']['reports_text'];
$action_url = $utils->siteUrl('/admin/reports/actions/update.php');

include_once '../components/layout-header.php';
include_once APP_PATH . 'components/table-tools.php';
?>

<ul class="nav nav-underline tabs">
    <li class="nav-item">
        <a class="nav-link <?= $is_closed ? '' : 'active' ?>" <?= $is_closed ? '' : 'aria-current="page"' ?> href="view.php"><?= $lang['admin']['reports_open'] ?> <span class="number">(<?= $count_open ?>)</span></a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $is_closed ? 'active' : '' ?>" <?= $is_closed ? 'aria-current="page"' : '' ?> href="view.php?status=closed"><?= $lang['admin']['reports_closed'] ?> <span class="number">(<?= $count_closed ?>)</span></a>
    </li>
</ul>

<?php if (!$is_closed) : ?>
    <?php if (!$reported_files) : ?>
        <div class="panel"><?= $empty('check2-circle', $lang['admin']['no_open_reports']) ?></div>
    <?php endif; ?>

    <?php foreach ($reported_files as $file_id => $file_reports) : ?>
        <?php
        $file = $handler->getFile($file_id);
        $file_name = $file ? json_decode($file->file_data)->filename : $file_reports[0]->filename;
        $owner = $file ? $user->get($user->getByUserId($file->user_id)) : null;
        ?>
        <form class="panel report" method="post" action="<?= $action_url ?>" id="file-<?= $utils->html($file_id) ?>">
            <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
            <input type="hidden" name="file_id" value="<?= $utils->html($file_id) ?>">

            <div class="panel-bar">
                <span class="file-icon" aria-hidden="true"><i class="bi bi-<?= $handler->getIcon($file_name) ?>"></i></span>
                <div class="item-text">
                    <?php if ($file) : ?>
                        <h2 class="cell-title"><a class="cell-title" href="<?= $utils->siteUrl('/download.php?file_id=' . urlencode($file_id)) ?>" target="_blank"><?= $utils->html($file_name) ?></a><?= $file_tags($file) ?></h2>
                        <span class="text-secondary small">
                            <?= $lang['admin']['owner'] ?>:
                            <?php if ($owner) : ?>
                                <a href="<?= $utils->siteUrl("/admin/users/edit.php?id={$owner->id}") ?>"><?= $utils->html($owner->username) ?></a>
                            <?php else : ?>
                                <?= $lang['admin']['guest'] ?>
                            <?php endif; ?>
                        </span>
                    <?php else : ?>
                        <h2 class="cell-title"><?= $utils->html($file_name) ?></h2>
                        <span class="text-secondary small"><?= $lang['admin']['file_is_gone'] ?></span>
                    <?php endif; ?>
                </div>
            </div>

            <ul class="report-list">
                <?php foreach ($file_reports as $report) : ?>
                    <li>
                        <div class="report-head">
                            <span class="tag tag-warning"><?= $report_types[$report->type] ?? $report_types['other'] ?></span>
                            <a href="mailto:<?= $utils->html($report->reporter) ?>"><?= $utils->html($report->reporter) ?></a>
                            <time class="number"><?= $date($report->created_at) ?></time>
                        </div>
                        <?php if (trim($report->reason) !== '') : ?>
                            <p class="report-text" dir="auto"><?= htmlspecialchars($report->reason, ENT_QUOTES, 'UTF-8') ?></p>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>

            <div class="panel-foot">
                <?php if ($file) : ?>
                    <button class="btn btn-outline-danger" type="button" data-bs-toggle="modal" data-bs-target="#delete-dialog" data-set="#delete-file-id" data-value="<?= $utils->html($file_id) ?>">
                        <i class="bi bi-trash me-2" aria-hidden="true"></i><?= $lang['admin']['delete_file'] ?>
                    </button>
                    <?php if (!$file->is_banned) : ?>
                        <button class="btn btn-danger" type="submit" name="action" value="block">
                            <i class="bi bi-slash-circle me-2" aria-hidden="true"></i><?= $lang['admin']['block_file'] ?>
                        </button>
                    <?php endif; ?>
                <?php endif; ?>
                <button class="btn btn-default order-first me-auto" type="submit" name="action" value="dismiss"><?= $lang['admin']['dismiss'] ?></button>
            </div>
        </form>
    <?php endforeach; ?>

    <?php if ($total > $per_page) : ?>
        <div class="panel"><?php include_once APP_PATH . 'components/pagination.php'; ?></div>
    <?php endif; ?>

    <form method="post" action="<?= $action_url ?>">
        <?= $utils->input('csrf', $_SESSION['csrf']); ?>
        <input type="hidden" name="action" value="delete">
        <input type="hidden" name="file_id" id="delete-file-id" value="">
        <?= $delete_dialog($lang['admin']['delete_reported_file'], $lang['admin']['delete_reported_file_text']) ?>
    </form>
<?php elseif (!$closed_reports) : ?>
    <div class="panel"><?= $empty('inbox', $lang['admin']['no_closed_reports']) ?></div>
<?php else : ?>
    <div class="panel" data-table>
        <form method="post" action="<?= $action_url ?>">
            <?= $utils->input('csrf', $_SESSION['csrf']); ?>
            <?= $selection_bar ?>

            <table class="table table-hover data-table">
                <thead>
                    <tr>
                        <?= $check_all ?>
                        <th scope="col"><?= $lang['admin']['file'] ?></th>
                        <th scope="col"><?= $lang['admin']['reporter'] ?></th>
                        <th scope="col"><?= $lang['admin']['report_result'] ?></th>
                        <th scope="col"><?= $lang['admin']['closed_by'] ?></th>
                        <th scope="col"><?= $lang['admin']['closed_on'] ?></th>
                        <th class="cell-actions" scope="col"><span class="visually-hidden"><?= $lang['general']['actions'] ?></span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($closed_reports as $report) : ?>
                        <tr>
                            <?= $row_check('reportid', $report->id, $report->filename) ?>
                            <td class="text-break">
                                <span class="fw-semibold"><?= $utils->html($report->filename) ?></span>
                                <div class="text-secondary"><?= $report_types[$report->type] ?? $report_types['other'] ?></div>
                                <?php if (trim($report->reason) !== '') : ?>
                                    <details class="small">
                                        <summary><?= $lang['admin']['show_reason'] ?></summary>
                                        <p class="report-text" dir="auto"><?= htmlspecialchars($report->reason, ENT_QUOTES, 'UTF-8') ?></p>
                                    </details>
                                <?php endif; ?>
                            </td>
                            <td class="cell-detail text-break" data-label="<?= $lang['admin']['reporter'] ?>"><?= $utils->html($report->reporter) ?></td>
                            <td class="cell-detail" data-label="<?= $lang['admin']['report_result'] ?>">
                                <span class="tag <?= $report->result === 'dismissed' ? '' : 'tag-danger' ?>"><?= $lang['admin']["result_{$report->result}"] ?? '' ?></span>
                            </td>
                            <td class="cell-detail" data-label="<?= $lang['admin']['closed_by'] ?>"><?= $utils->html($report->closed_by) ?></td>
                            <td class="cell-detail number text-nowrap" data-label="<?= $lang['admin']['closed_on'] ?>"><?= $date($report->closed_at) ?></td>
                            <?= $row_menu($report->filename, [], $report->id, '', $report->result === 'dismissed' ? sprintf(
                                '<li><button class="dropdown-item" type="submit" name="reopen" value="%d"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>%s</button></li>',
                                $report->id,
                                $lang['admin']['reopen']
                            ) : '') ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <?= $delete_dialog($lang['admin']['delete_reports'], $lang['admin']['cannot_undo']) ?>
        </form>

        <?php include_once APP_PATH . 'components/pagination.php'; ?>
    </div>
<?php endif; ?>

<?php include_once '../components/layout-footer.php'; ?>
