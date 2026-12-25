<?php
include_once 'session.php';
include_once APP_PATH . 'logic/supportedLogic.php';

$band = [
    'title' => $lang['general']['supported_formats'],
    'text' => str_replace('{size}', $utils->html($max_size), $lang['general']['upload_limit']),
    'is_dark' => true,
    'actions' => '<div class="search">
        <i class="bi bi-search" aria-hidden="true"></i>
        <label class="visually-hidden" for="format">' . $lang['general']['search_formats'] . '</label>
        <input class="form-control" type="search" id="format" placeholder="' . $lang['general']['search_formats'] . '" data-filter-items=".formats li">
    </div>',
];

$icons = [
    'image' => 'image',
    'video' => 'film',
    'audio' => 'music-note-beamed',
    'document' => 'file-earmark-text',
    'archive' => 'file-earmark-zip',
    'other' => 'three-dots',
];

include_once 'components/header.php';
?>

<div class="format-groups">
    <?php foreach ($formats as $type => $extensions) : ?>
        <section class="panel format-group" data-filter-group>
            <h2 class="h6"><i class="bi bi-<?= $icons[$type] ?>" aria-hidden="true"></i><?= $lang['admin']["type_{$type}"] ?></h2>
            <ul class="formats">
                <?php foreach ($extensions as $extension) : ?>
                    <li class="tag">.<?= $utils->html($extension) ?></li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endforeach; ?>
</div>

<?php include_once 'components/footer.php'; ?>
