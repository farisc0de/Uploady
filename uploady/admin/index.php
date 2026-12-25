<?php
include_once 'session.php';
include_once 'logic/homeLogic.php';

$page_title = $lang['admin']['dashboard'];

include_once 'components/layout-header.php';
include_once APP_PATH . 'components/table-tools.php';

$statistics = [
    [$lang['admin']['files'], $count_files, 'folder2', '/admin/files/view.php', $used_storage],
    [$lang['admin']['new_files_week'], $count_new_files, 'cloud-arrow-up', '/admin/files/view.php', null],
    [$lang['general']['download_count'], $count_downloads, 'download', '/admin/files/view.php?sort=downloads&amp;order=desc', null],
    [$lang['admin']['users'], $count_users, 'people', '/admin/users/view.php', null],
];
?>

<?php foreach ($notices as [$text, $url, $link_text]) : ?>
    <div class="alert alert-warning d-flex align-items-center gap-2" role="status">
        <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
        <span class="me-auto"><?= $text ?></span>
        <a class="alert-link text-nowrap" href="<?= $utils->siteUrl($url) ?>"><?= $link_text ?></a>
    </div>
<?php endforeach; ?>

<div class="stats">
    <?php foreach ($statistics as [$text, $count, $icon, $url, $detail]) : ?>
        <a class="panel stat" href="<?= $utils->siteUrl($url) ?>">
            <span class="stat-label"><i class="bi bi-<?= $icon ?>" aria-hidden="true"></i><?= $text ?></span>
            <span class="stat-value number"><?= number_format($count) ?><?php if ($detail) : ?> <small dir="ltr"><?= $detail ?></small><?php endif; ?></span>
        </a>
    <?php endforeach; ?>
</div>

<div class="split split-wide">
    <section class="panel">
        <div class="panel-bar justify-content-between">
            <h2 class="h6 mb-0"><?= $lang['admin']['uploads_30_days'] ?></h2>
            <span class="text-secondary number"><?= number_format(array_sum($uploads_per_day)) ?></span>
        </div>
        <div class="panel-body">
            <div class="chart" role="img" aria-label="<?= $lang['admin']['uploads_30_days'] ?>: <?= array_sum($uploads_per_day) ?>">
                <?php foreach ($uploads_per_day as $day => $count) : ?>
                    <div class="chart-bar" title="<?= $day ?>: <?= $count ?>">
                        <span style="height: <?= round($count / $most_uploads * 100, 1) ?>%"></span>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="chart-axis number">
                <span><?= array_key_first($uploads_per_day) ?></span>
                <span><?= array_key_last($uploads_per_day) ?></span>
            </div>
        </div>
    </section>

    <section class="panel">
        <div class="panel-bar">
            <h2 class="h6 mb-0"><?= $lang['admin']['top_countries'] ?></h2>
        </div>
        <?php if (!$countries) : ?>
            <?= $empty('geo-alt', $lang['admin']['no_countries']) ?>
        <?php else : ?>
            <ul class="meter-list">
                <?php foreach ($countries as $code => $count) : ?>
                    <li>
                        <span><?= $utils->html($country_names[$code] ?? $code) ?></span>
                        <span class="number text-secondary"><?= number_format($count) ?></span>
                        <span class="meter"><span style="width: <?= round($count / max($countries) * 100, 1) ?>%"></span></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>

<div class="split">
    <section class="panel">
        <div class="panel-bar justify-content-between">
            <h2 class="h6 mb-0"><?= $lang['admin']['latest_files'] ?></h2>
            <a href="<?= $utils->siteUrl('/admin/files/view.php') ?>"><?= $lang['admin']['show_all'] ?></a>
        </div>
        <?php if (!$latest_files) : ?>
            <?= $empty('folder2-open', $lang['admin']['no_files_yet']) ?>
        <?php else : ?>
            <ul class="item-list">
                <?php foreach ($latest_files as $file) : ?>
                    <?php $file_name = json_decode($file->file_data)->filename ?? $file->file_id; ?>
                    <li>
                        <span class="file-icon" aria-hidden="true"><i class="bi bi-<?= $upload->getIcon($file_name) ?>"></i></span>
                        <div class="item-text">
                            <a class="cell-title" href="<?= $utils->siteUrl('/download.php?file_id=' . urlencode($file->file_id)) ?>" target="_blank"><?= $utils->html($file_name) ?></a>
                            <div class="text-secondary"><?= $utils->html($file->owner ?? $lang['admin']['guest']) ?></div>
                        </div>
                        <time class="text-secondary number text-nowrap"><?= $date($file->uploaded_at) ?></time>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <section class="panel">
        <div class="panel-bar justify-content-between">
            <h2 class="h6 mb-0"><?= $lang['admin']['latest_users'] ?></h2>
            <a href="<?= $utils->siteUrl('/admin/users/view.php') ?>"><?= $lang['admin']['show_all'] ?></a>
        </div>
        <ul class="item-list">
            <?php foreach ($latest_users as $u) : ?>
                <?php [$status, $color] = $user->getStatus($u); ?>
                <li>
                    <span class="avatar" aria-hidden="true"><?= $utils->html(mb_substr(html_entity_decode($u->username, ENT_QUOTES), 0, 1)) ?></span>
                    <div class="item-text">
                        <a class="cell-title" href="<?= $utils->siteUrl("/admin/users/edit.php?id={$u->id}") ?>"><?= $utils->html($u->username) ?></a>
                        <div class="text-secondary"><?= $utils->html($u->email) ?></div>
                    </div>
                    <span class="tag <?= $color ?>"><?= $lang['admin']["status_{$status}"] ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
</div>

<?php include_once 'components/layout-footer.php'; ?>
