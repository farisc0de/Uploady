<?php

// The comments below a file. $file, $can_manage and $comments have to be set before

$comments_per_page = 20;
$comment_total = (int) ($comments->count([$file])[$file->file_id] ?? 0);

// Guests only see this part if there is something to read
if (!$data && $comment_total === 0) {
    return;
}

$comment_pages = max(1, (int) ceil($comment_total / $comments_per_page));
$comment_page = min(max(1, (int) (is_string($_GET['comments'] ?? null) ? $_GET['comments'] : 1)), $comment_pages);
$comment_list = $comments->getPage($file->file_id, $comments_per_page, ($comment_page - 1) * $comments_per_page);
$comment_url = $utils->siteUrl('/actions/comment.php');

$comment_successes = ['comment_added', 'comment_deleted'];
$comment_message = is_string($_GET['msg'] ?? null) ? $_GET['msg'] : '';
$is_comment_success = in_array($comment_message, $comment_successes, true);
$is_comment_error = in_array($comment_message, ['comment_length', 'comment_limit', 'csrf_error'], true);
?>
<section class="comments" id="comments">
    <h2><?= $lang['general']['comments'] ?> <span class="text-secondary number"><?= $comment_total ?></span></h2>

    <?php if ($is_comment_success || $is_comment_error) : ?>
        <?= $utils->alert($lang['general'][$comment_message], $is_comment_success ? 'success' : 'danger', $is_comment_success ? 'check-circle' : 'x-circle') ?>
    <?php endif; ?>

    <?php if ($data) : ?>
        <form class="panel comment-form" method="post" action="<?= $comment_url ?>">
            <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
            <input type="hidden" name="file_id" value="<?= $utils->html($file->file_id) ?>">
            <label class="visually-hidden" for="comment-text"><?= $lang['general']['write_comment'] ?></label>
            <textarea class="form-control" id="comment-text" name="text" rows="3" maxlength="<?= Uploady\Comments::MAX_LENGTH ?>" placeholder="<?= $lang['general']['write_comment'] ?>" dir="auto" required aria-describedby="comment-help"></textarea>
            <div class="comment-form-foot">
                <span class="form-text mt-0" id="comment-help"><?= $lang['general']['comment_help'] ?></span>
                <button class="btn btn-primary" type="submit"><?= $lang['general']['send_comment'] ?></button>
            </div>
        </form>
    <?php else : ?>
        <p><a href="<?= $utils->siteUrl('/login.php') ?>"><?= $lang['general']['login_to_comment'] ?></a></p>
    <?php endif; ?>

    <?php if ($comment_list) : ?>
        <ul class="panel comment-list">
            <?php foreach ($comment_list as $comment) : ?>
                <li>
                    <span class="avatar" aria-hidden="true"><?= $utils->html(mb_substr(html_entity_decode($comment->username, ENT_QUOTES), 0, 1)) ?></span>
                    <div class="comment-text">
                        <div class="comment-head">
                            <strong><bdi><?= $utils->html($comment->username) ?></bdi></strong>
                            <?php if ($comment->owner_id === $file->user_id) : ?>
                                <span class="tag tag-brand"><?= $lang['admin']['owner'] ?></span>
                            <?php endif; ?>
                            <time class="text-secondary small number" dir="ltr"><?= date('Y-m-d H:i', strtotime($comment->created_at)) ?></time>
                        </div>
                        <p dir="auto"><?= nl2br(htmlspecialchars($comment->text, ENT_QUOTES, 'UTF-8')) ?></p>
                    </div>
                    <?php if ($can_manage || ($data && $comment->user_id == $data->id)) : ?>
                        <form method="post" action="<?= $comment_url ?>" data-confirm="<?= $lang['general']['delete_comment_question'] ?>">
                            <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                            <input type="hidden" name="file_id" value="<?= $utils->html($file->file_id) ?>">
                            <button class="btn btn-icon" type="submit" name="delete" value="<?= (int) $comment->id ?>" title="<?= $lang['general']['delete'] ?>">
                                <i class="bi bi-trash" aria-hidden="true"></i><span class="visually-hidden"><?= $lang['general']['delete'] ?></span>
                            </button>
                        </form>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <?php if ($comment_pages > 1) : ?>
        <nav class="comment-pages" aria-label="<?= $lang['general']['comments'] ?>">
            <?php if ($comment_page > 1) : ?>
                <a class="btn btn-default" href="<?= $page_url(['comments' => $comment_page - 1, 'msg' => '']) ?>#comments"><?= $lang['general']['newer_comments'] ?></a>
            <?php endif; ?>
            <?php if ($comment_page < $comment_pages) : ?>
                <a class="btn btn-default ms-auto" href="<?= $page_url(['comments' => $comment_page + 1, 'msg' => '']) ?>#comments"><?= $lang['general']['older_comments'] ?></a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
</section>
