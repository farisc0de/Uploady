<?php
include_once 'session.php';
include_once APP_PATH . 'logic/deleteLogic.php';
?>

<?php include_once 'components/header.php'; ?>

<div class="container pb-5 pt-5">
    <div class="row justify-content-center text-center">
        <div class="col-sm-12 col-md-8 col-lg-8">
            <div class="card">
                <div class="card-header">
                    <?= $lang["general"]['delete_file_title'] ?>
                </div>
                <div class="card-body">
                    <div class="border border-primary bg-primary rounded">
                        <p class="pt-3 text-light"><?= $msg; ?></p>
                    </div>
                    <?php if (isset($confirm)) : ?>
                        <p class="mt-3 text-break"><?= htmlspecialchars($file->filename, ENT_QUOTES, 'UTF-8'); ?></p>
                        <form method="POST">
                            <?= $utils->input('csrf', $_SESSION['csrf']); ?>
                            <button type="submit" class="btn btn-danger"><?= $lang["general"]['delete_file_title'] ?></button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include_once 'components/footer.php'; ?>
