<?php
include_once 'session.php';
include_once APP_PATH . 'logic/pageLogic.php';

$page_styles = ['css/page-content.css'];

include_once 'components/header.php';
?>

<article class="article">
    <h1><?= $page_content->title ?></h1>
    <div class="page-content"><?= $page_content->content ?></div>
</article>

<?php include_once 'components/footer.php'; ?>
