<?php
include_once '../session.php';
include_once 'logic/viewLogic.php';

$page_title = $lang['admin']['activity'];
$page_text = $lang['admin']['activity_text'];

include_once '../components/layout-header.php';
include_once APP_PATH . 'components/table-tools.php';
?>

<div class="panel">
    <form class="panel-bar" method="get" role="search">
        <?php if ($filters['user']) : ?>
            <input type="hidden" name="user" value="<?= $filters['user'] ?>">
        <?php endif; ?>

        <div class="search flex-grow-1">
            <i class="bi bi-search" aria-hidden="true"></i>
            <label class="visually-hidden" for="search"><?= $lang['admin']['search_activity'] ?></label>
            <input class="form-control" type="search" id="search" name="search" placeholder="<?= $lang['admin']['search_activity'] ?>" value="<?= $utils->html($filters['search']) ?>">
        </div>

        <div>
            <label class="visually-hidden" for="group"><?= $lang['admin']['activity_group'] ?></label>
            <select class="form-select" id="group" name="group" data-auto-submit>
                <option value=""><?= $lang['admin']['all_activity'] ?></option>
                <?php foreach (array_keys(Uploady\ActivityLog::ACTIONS) as $option) : ?>
                    <option value="<?= $option ?>" <?= $filters['group'] === $option ? 'selected' : '' ?>><?= $lang['admin']["log_group_{$option}"] ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <?php if ($filters['user']) : ?>
            <span class="tag tag-brand"><i class="bi bi-person" aria-hidden="true"></i><?= $utils->html($filters['username'] ?: ($entries[0]->username ?? $filters['user'])) ?></span>
        <?php endif; ?>

        <?php if ($has_filters) : ?>
            <a class="btn btn-default" href="view.php"><?= $lang['admin']['clear_filters'] ?></a>
        <?php endif; ?>
    </form>

    <?php if (!$entries) : ?>
        <?= $empty('clock-history', $lang['admin']['no_activity']) ?>
    <?php else : ?>
        <table class="table table-hover data-table log-table">
            <thead>
                <tr>
                    <th scope="col"><?= $lang['admin']['activity_action'] ?></th>
                    <th scope="col"><?= $lang['admin']['user'] ?></th>
                    <th scope="col"><?= $lang['admin']['ip_address'] ?></th>
                    <th scope="col"><?= $lang['admin']['activity_time'] ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($entries as $entry) : ?>
                    <?php
                    $is_warning = in_array($entry->action, ['login_failed', 'login_code_failed', 'login_locked'], true);
                    $changes = $show_changes($entry);
                    ?>
                    <tr>
                        <td>
                            <div class="d-flex align-items-center gap-3">
                                <span class="file-icon <?= $is_warning ? 'text-danger' : '' ?>" aria-hidden="true"><i class="bi bi-<?= $is_warning ? 'exclamation-triangle' : ($action_icons[$entry->action] ?? 'clock-history') ?>"></i></span>
                                <div class="text-break">
                                    <span class="fw-semibold"><?= $lang['admin']["log_{$entry->action}"] ?? $utils->html($entry->action) ?></span>
                                    <?php if ($entry->subject !== '') : ?>
                                        <bdi class="log-subject"><?= $utils->html($entry->subject) ?></bdi>
                                    <?php endif; ?>
                                    <?php if ($changes !== '') : ?>
                                        <div class="log-changes"><?= $changes ?></div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </td>
                        <td class="cell-detail text-break" data-label="<?= $lang['admin']['user'] ?>">
                            <?php if ($entry->account_exists) : ?>
                                <a href="view.php?user=<?= $entry->user_id ?>"><?= $utils->html($entry->username) ?></a>
                            <?php elseif ($entry->username !== '') : ?>
                                <?= $utils->html($entry->username) ?>
                            <?php else : ?>
                                <span class="text-secondary"><?= $lang['admin']['unknown_account'] ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="cell-detail number text-break" data-label="<?= $lang['admin']['ip_address'] ?>"><?= $ltr($entry->ip_address) ?></td>
                        <td class="cell-detail number text-nowrap" data-label="<?= $lang['admin']['activity_time'] ?>"><?= $date($entry->created_at) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <?php include_once APP_PATH . 'components/pagination.php'; ?>
    <?php endif; ?>
</div>

<?php include_once '../components/layout-footer.php'; ?>
