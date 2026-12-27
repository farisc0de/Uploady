<?php
include_once 'session.php';
include_once APP_PATH . 'logic/requestLogic.php';

use Uploady\Form;

$page_scripts = $request && !$is_locked ? ['js/upload.js'] : [];

include_once 'components/header.php';
?>

<?php if (!$request) : ?>
    <div class="notice panel">
        <span class="notice-icon" aria-hidden="true"><i class="bi bi-inbox"></i></span>
        <h1><?= $title ?></h1>
        <p><?= $lang['general']['request_unavailable_text'] ?></p>
    </div>
<?php elseif ($is_locked) : ?>
    <div class="notice panel">
        <span class="notice-icon" aria-hidden="true"><i class="bi bi-lock"></i></span>
        <h1><?= $title ?></h1>
        <p><?= $lang['general']['request_locked_text'] ?></p>

        <?php if (isset($error)) : ?>
            <?= $utils->alert($error, 'danger', 'x-circle') ?>
        <?php endif; ?>

        <form class="notice-form" method="post">
            <?= $utils->input('csrf', $_SESSION['csrf']); ?>
            <?= Form::password('password', $lang['general']['password'], $password_texts, ['required' => true, 'autocomplete' => 'off', 'autofocus' => true]) ?>
            <button class="btn btn-primary btn-lg w-100" type="submit"><?= $lang['general']['request_unlock'] ?></button>
        </form>
    </div>
<?php else : ?>
    <script>
        const uploadTexts = <?= json_encode(array_intersect_key($lang['general'], array_flip([
                                'file_is_too_large',
                                'file_type_is_not_allowed',
                                'upload_waiting',
                                'upload_checking',
                                'upload_failed',
                                'upload_reconnecting',
                                'request_sent',
                            ])), JSON_HEX_TAG); ?>;
    </script>

    <article class="request">
        <h1 class="text-break" dir="auto"><?= htmlspecialchars($request->title, ENT_QUOTES, 'UTF-8') ?></h1>

        <?php if ($request->message !== '') : ?>
            <p class="request-message text-break" dir="auto"><?= nl2br(htmlspecialchars($request->message, ENT_QUOTES, 'UTF-8')) ?></p>
        <?php endif; ?>

        <ul class="request-facts">
            <?php foreach ($facts as $icon => $fact) : ?>
                <li><i class="bi bi-<?= $icon ?>" aria-hidden="true"></i><?= $fact ?></li>
            <?php endforeach; ?>
        </ul>

        <section class="panel uploader" data-uploader data-part-url="<?= $utils->siteUrl('/actions/upload_request.php') ?>" data-part-size="<?= Uploady\PartialUploads::partSize() ?>" data-request="<?= $request->code ?>" data-max-size="<?= $max_bytes ?>" data-free="" data-extensions="<?= implode(',', Uploady\FileTypes::extensions()) ?>">
            <?= $utils->input('csrf', $_SESSION['csrf']); ?>

            <div class="panel-body">
                <?= Form::input('sender', $lang['general']['request_sender'], '', ['maxlength' => 100, 'autocomplete' => 'name', 'dir' => 'auto', 'data-sender' => true], $lang['general']['request_sender_help']) ?>
            </div>

            <input class="visually-hidden" type="file" id="file" multiple>
            <label class="drop-area" for="file">
                <i class="bi bi-cloud-arrow-up" aria-hidden="true"></i>
                <strong><?= $lang['general']['drop_files'] ?></strong>
                <span class="btn btn-primary"><?= $lang['general']['upload_select_title'] ?></span>
                <span class="text-secondary small"><?= str_replace('{size}', $utils->html($max_size), $lang['general']['upload_limit']) ?></span>
            </label>
            <noscript><p class="p-3 mb-0"><?= $lang['general']['request_needs_js'] ?></p></noscript>

            <ul class="upload-list" data-list aria-live="polite"></ul>

            <div class="upload-foot">
                <a href="<?= $utils->siteUrl('/supported.php') ?>" target="_blank"><?= $lang['general']['supported_formats'] ?></a>
            </div>

            <template>
                <li class="upload" data-state="waiting">
                    <span class="file-icon" data-icon aria-hidden="true"><i class="bi bi-file-earmark"></i></span>
                    <div class="upload-text">
                        <span class="cell-title" data-name></span>
                        <span class="text-secondary small number" data-status></span>
                        <progress max="100" value="0"></progress>
                    </div>
                    <div class="upload-actions">
                        <button class="btn btn-default" type="button" data-retry><?= $lang['general']['try_again'] ?></button>
                        <button class="btn btn-icon" type="button" data-cancel title="<?= $lang['general']['cancel_upload'] ?>">
                            <i class="bi bi-x-lg" aria-hidden="true"></i><span class="visually-hidden"><?= $lang['general']['cancel_upload'] ?></span>
                        </button>
                        <button class="btn btn-icon" type="button" data-close title="<?= $lang['admin']['close'] ?>">
                            <i class="bi bi-x-lg" aria-hidden="true"></i><span class="visually-hidden"><?= $lang['admin']['close'] ?></span>
                        </button>
                    </div>
                </li>
            </template>
        </section>
    </article>
<?php endif; ?>

<?php include_once 'components/footer.php'; ?>
