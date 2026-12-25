<?php

// Shown instead of every admin page while the database is older than the code.
// Most of these pages would fail without the new tables

use Uploady\Form;

http_response_code(503);

$upgrade_error = $database_upgrade->getError();
$page_title = $lang['admin']['db_update'];
$page_text = $lang['admin'][$upgrade_error === '' ? 'db_update_running' : 'db_update_text'];

include_once __DIR__ . '/layout-header.php';
?>

<?php if ($upgrade_error !== '') : ?>
    <div class="alert alert-danger" role="alert">
        <?= $lang['admin']['db_update_error'] ?><br>
        <code dir="ltr"><?= htmlspecialchars($upgrade_error, ENT_QUOTES, 'UTF-8') ?></code>
    </div>

    <div class="panel mb-3">
        <div class="panel-body">
            <p><?= $lang['admin']['db_update_permissions'] ?></p>
            <?= Form::textarea('upgrade_sql', str_replace('{database}', $utils->html(DB_NAME), $lang['admin']['db_update_sql']), $database_upgrade->getSql(), ['rows' => 10, 'readonly' => true, 'dir' => 'ltr', 'spellcheck' => 'false', 'class' => 'form-control font-monospace small']) ?>
        </div>
        <div class="panel-foot">
            <button class="btn btn-default" type="button" data-copy-from="upgrade_sql" data-copied="<?= $lang['general']['copied'] ?>">
                <i class="bi bi-copy me-1" aria-hidden="true"></i><span data-label><?= $lang['general']['copy'] ?></span>
            </button>
            <a class="btn btn-primary" href="<?= $utils->siteUrl('/admin/index.php') ?>"><?= $lang['admin']['check_again'] ?></a>
        </div>
    </div>
<?php else : ?>
    <a class="btn btn-primary" href="<?= $utils->siteUrl('/admin/index.php') ?>"><?= $lang['admin']['check_again'] ?></a>
<?php endif; ?>

<?php include_once __DIR__ . '/layout-footer.php'; ?>
