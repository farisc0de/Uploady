<?php
include_once '../session.php';
include_once 'logic/requestsLogic.php';

$new_url = $utils->siteUrl('/profile/request.php');
$band = [
    'title' => $title,
    'text' => $lang['general']['requests_text'],
    'back' => ['/profile/my_files.php', $lang['general']['my_files']],
    'actions' => '<a class="btn btn-primary" href="' . $new_url . '"><i class="bi bi-plus-lg me-2" aria-hidden="true"></i>' . $lang['general']['new_request'] . '</a>',
];

include_once APP_PATH . 'components/header.php';

$filters = ['sort' => '', 'order' => ''];
include_once APP_PATH . 'components/table-tools.php';
?>

<?php if ($message) : ?>
    <?= $utils->alert($message, $color, $color === 'success' ? 'check-circle' : 'x-circle') ?>
<?php endif; ?>

<div class="panel">
    <?php if (!$list) : ?>
        <?= $empty('inbox', $lang['general']['no_requests']) ?>
    <?php else : ?>
        <form method="post" action="<?= $utils->siteUrl('/profile/actions/request.php') ?>">
            <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">

            <table class="table table-hover data-table">
                <thead>
                    <tr>
                        <th scope="col"><?= $lang['general']['request_title'] ?></th>
                        <th scope="col"><?= $lang['admin']['status'] ?></th>
                        <th scope="col"><?= $lang['general']['request_received'] ?></th>
                        <th scope="col"><?= $lang['general']['request_until'] ?></th>
                        <th class="cell-actions" scope="col"><span class="visually-hidden"><?= $lang['general']['actions'] ?></span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($list as $row) : ?>
                        <?php
                        $status = Uploady\UploadRequests::getStatus($row);
                        $link = $requests->getLink($row);
                        $row_title = htmlspecialchars($row->title, ENT_QUOTES, 'UTF-8');
                        $edit_url = $utils->siteUrl("/profile/request.php?id={$row->id}");
                        $files_url = $utils->siteUrl("/profile/my_files.php?request={$row->id}");
                        $button = fn($name, $icon, $text, $more = '') => "<li><button class=\"dropdown-item\" type=\"submit\" name=\"{$name}\" value=\"{$row->id}\" {$more}><i class=\"bi bi-{$icon}\" aria-hidden=\"true\"></i>{$text}</button></li>";
                        $items = ($can_share && $status === 'open'
                            ? '<li><button class="dropdown-item" type="button" ' . $share($link, $row->title) . '><i class="bi bi-share" aria-hidden="true"></i>' . $lang['general']['share'] . '</button></li>'
                            : '')
                            . ($row->is_open
                                ? $button('close', 'pause-circle', $lang['general']['request_close'])
                                : $button('open', 'play-circle', $lang['general']['request_reopen']))
                            . $button('delete', 'trash', $lang['general']['delete'], 'data-confirm="' . $lang['general']['request_delete_question'] . '"');
                        ?>
                        <tr>
                            <td>
                                <a class="cell-title text-break" href="<?= $edit_url ?>"><bdi><?= $row_title ?></bdi></a>
                                <?php if ($row->password !== null) : ?>
                                    <i class="bi bi-lock ms-2 text-secondary" title="<?= $lang['general']['has_password'] ?>" aria-hidden="true"></i><span class="visually-hidden"><?= $lang['general']['has_password'] ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="cell-detail" data-label="<?= $lang['admin']['status'] ?>">
                                <span class="tag <?= $status === 'open' ? 'tag-success' : '' ?>"><?= $lang['general']["request_{$status}"] ?></span>
                            </td>
                            <td class="cell-detail number" data-label="<?= $lang['general']['request_received'] ?>">
                                <a href="<?= $files_url ?>"><?= $ltr($row->received . ($row->max_files ? " / {$row->max_files}" : '')) ?></a>
                            </td>
                            <td class="cell-detail number text-nowrap" data-label="<?= $lang['general']['request_until'] ?>">
                                <?= $row->expires_at ? $ltr(date('Y-m-d', (int) $row->expires_at)) : '<span class="text-secondary">' . $lang['admin']['no_limit'] . '</span>' ?>
                            </td>
                            <?= $row_menu(
                                $row->title,
                                [
                                    [$link, 'box-arrow-up-right', $lang['admin']['open_page']],
                                    [$files_url, 'folder2', $lang['admin']['show_files']],
                                    [$edit_url, 'pencil', $lang['general']['edit']],
                                ],
                                null,
                                '<button class="btn btn-default" type="button" data-copy="' . $link . '" data-copied="' . $lang['general']['copied'] . '"><i class="bi bi-link-45deg me-1" aria-hidden="true"></i><span data-label>' . $lang['general']['copy_link'] . '</span></button>',
                                $items
                            ) ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </form>
    <?php endif; ?>
</div>

<?php include_once APP_PATH . 'components/footer.php'; ?>
