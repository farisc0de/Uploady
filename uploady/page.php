<?php
include_once 'session.php';
include_once APP_PATH . 'logic/pageLogic.php';

$page_styles = ['css/page-content.css'];
$page_scripts = ['js/page.js'];
$band = ['title' => $title, 'is_dark' => true];

include_once 'components/header.php';
?>

<div class="document">
    <aside class="document-nav">
        <?php if (count($menu_pages) > 1) : ?>
            <nav aria-labelledby="pages-title">
                <h2 id="pages-title"><?= $lang['admin']['pages'] ?></h2>
                <?php foreach ($menu_pages as $menu_slug => $menu_title) : ?>
                    <a href="<?= $page_link($menu_slug) ?>" <?= $menu_slug === $slug ? 'aria-current="page"' : '' ?>><?= $utils->html($menu_title) ?></a>
                <?php endforeach; ?>
            </nav>
        <?php endif; ?>

        <nav aria-labelledby="contents-title" data-contents hidden>
            <h2 id="contents-title"><?= $lang['general']['on_this_page'] ?></h2>
        </nav>
    </aside>

    <article class="panel page-content" data-content><?= $page_content->content ?></article>
</div>

<?php include_once 'components/footer.php'; ?>
