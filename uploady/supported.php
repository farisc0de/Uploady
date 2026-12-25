<?php
include_once 'session.php';
include_once APP_PATH . 'logic/supportedLogic.php';
include_once 'components/header.php';
?>

<div class="app-header">
    <div>
        <h1><?= $lang['general']['supported_formats'] ?></h1>
        <p><?= str_replace('{size}', $utils->html($max_size), $lang['general']['upload_limit']) ?></p>
    </div>
    <div class="search">
        <i class="bi bi-search" aria-hidden="true"></i>
        <label class="visually-hidden" for="format"><?= $lang['general']['search_formats'] ?></label>
        <input class="form-control" type="search" id="format" placeholder="<?= $lang['general']['search_formats'] ?>" data-filter-items=".formats li">
    </div>
</div>

<div class="panel">
    <?php foreach ($formats as $type => $extensions) : ?>
        <section class="format-group" data-filter-group>
            <h2 class="h6"><?= $lang['admin']["type_{$type}"] ?></h2>
            <ul class="formats">
                <?php foreach ($extensions as $extension) : ?>
                    <li class="tag">.<?= $utils->html($extension) ?></li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endforeach; ?>
</div>

<?php include_once 'components/footer.php'; ?>
