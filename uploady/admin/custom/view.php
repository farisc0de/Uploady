<?php
include_once '../session.php';

$page_title = $lang['admin']['custom_code'];
$page_text = $lang['admin']['custom_code_text'];
$page_scripts = ['vendor/ace/ace.js', 'js/code-editor.js'];

$text = $lang['admin'];
$custom_code = new Uploady\CustomCode($db);
$safe_url = $utils->siteUrl('/login.php?safe=1');
$action = fn($name) => $utils->siteUrl("/admin/custom/actions/{$name}.php");
$date = fn($time) => '<span class="number" dir="ltr">' . date('Y-m-d H:i', (int) $time) . '</span>';
$editors = [
    'css' => ['CSS', ''],
    'js' => ['JavaScript', $text['code_js_text']],
    'head' => [$text['code_head'], $text['code_head_text']],
];

include_once '../components/layout-header.php';
?>

<div class="alert alert-info" role="note">
    <?= $text['custom_code_safe'] ?> <a class="alert-link text-break" href="<?= $safe_url ?>" target="_blank" dir="ltr"><?= $safe_url ?></a>
</div>

<form method="post" action="<?= $action('preview') ?>" target="uploady-preview" data-code-form data-publish-url="<?= $action('save') ?>" data-published="<?= $text['code_published'] ?>" data-loaded="<?= $text['code_loaded'] ?>" data-error="<?= $text['msg_error'] ?>">
    <?= $utils->input('csrf', $_SESSION['csrf']); ?>

    <?php foreach ($editors as $type => [$title, $help]) : ?>
        <?php
        $draft = $custom_code->getDraft($type);
        $versions = $custom_code->getVersions($type);
        ?>
        <section class="panel mb-4" data-code="<?= $type ?>">
            <div class="panel-bar">
                <div>
                    <h2 class="h6 mb-0" id="title-<?= $type ?>"><?= $title ?></h2>
                    <?php if ($help) : ?>
                        <p class="text-secondary small mb-0 mt-1"><?= $help ?></p>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($draft) : ?>
                <div class="code-draft" data-draft>
                    <span><i class="bi bi-pencil me-2" aria-hidden="true"></i><?= strtr($text['code_draft'], ['{name}' => '<bdi>' . $utils->html($draft->username) . '</bdi>', '{date}' => $date($draft->created_at)]) ?></span>
                    <button class="btn btn-default" type="submit" formaction="<?= $action('discard') ?>" formtarget="_self" name="type" value="<?= $type ?>" data-confirm="<?= $text['code_discard_question'] ?>"><?= $text['code_discard'] ?></button>
                </div>
            <?php endif; ?>

            <div class="code-editor" dir="ltr" data-editor><?= htmlspecialchars($draft->code ?? Uploady\CustomFiles::code($type), ENT_QUOTES, 'UTF-8') ?></div>
            <textarea name="code[<?= $type ?>]" aria-labelledby="title-<?= $type ?>" hidden></textarea>

            <div class="panel-foot">
                <span class="me-auto" role="status" data-result></span>
                <button class="btn btn-default" type="submit" data-preview><i class="bi bi-eye me-2" aria-hidden="true"></i><?= $text['code_preview'] ?></button>
                <button class="btn btn-primary" type="button" data-publish><?= $text['code_publish'] ?></button>
            </div>

            <details class="code-history" data-history>
                <summary><?= $text['code_versions'] ?> <span class="number">(<?= count($versions) ?>)</span></summary>
                <?php if (!$versions) : ?>
                    <p class="text-secondary"><?= $text['code_no_versions'] ?></p>
                <?php else : ?>
                    <ul>
                        <?php foreach ($versions as $i => $version) : ?>
                            <li>
                                <span>
                                    <?= $date($version->created_at) ?>
                                    <?php if ($i === 0) : ?>
                                        <span class="tag tag-success ms-1"><?= $text['code_current'] ?></span>
                                    <?php endif; ?>
                                    <span class="text-secondary small d-block"><bdi><?= $utils->html($version->username) ?: $text['code_before'] ?></bdi> &middot; <span dir="ltr"><?= Uploady\FileTypes::sizeText($version->size) ?></span></span>
                                </span>
                                <span class="d-flex gap-2">
                                    <button class="btn btn-default" type="button" data-version-url="<?= $utils->siteUrl("/admin/custom/code.php?version={$version->id}") ?>"><?= $text['code_show'] ?></button>
                                    <?php if ($i > 0) : ?>
                                        <button class="btn btn-default" type="submit" formaction="<?= $action('restore') ?>" formtarget="_self" name="version" value="<?= $version->id ?>" data-confirm="<?= $text['code_restore_question'] ?>"><?= $text['code_restore'] ?></button>
                                    <?php endif; ?>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </details>
        </section>
    <?php endforeach; ?>
</form>

<?php include_once '../components/layout-footer.php'; ?>
