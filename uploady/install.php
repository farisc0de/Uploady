<?php
include_once 'config/config.php';
include_once APP_PATH . 'logic/installLogic.php';

use Uploady\Form;

$requirements = [['PHP ' . PHP_VERSION, PHP_VERSION_ID >= 80200]];

foreach ($is_installed as $library) {
    $requirements[] = [$library['name'], $library['status'] === 'Installed'];
}

foreach ($is_writable as $folder) {
    $requirements[] = ["Write access to {$folder['name']}", $folder['status'] === 'Writable'];
}

$is_ready = !in_array(false, array_column($requirements, 1), true);
$sent = fn($key) => is_string($_POST[$key] ?? null) ? htmlspecialchars($_POST[$key], ENT_QUOTES, 'UTF-8') : '';
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="light">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Install Uploady</title>
    <link rel="icon" href="<?= $utils->siteUrl('/favicon.png') ?>">
    <?php
    $utils->style('vendor/bootstrap/bootstrap.min.css');
    $utils->style('vendor/bootstrap-icons/bootstrap-icons.min.css');
    $utils->style('css/app.css');
    $utils->style('css/website.css');
    ?>
</head>

<body class="site">
    <main>
        <div class="site-main site-width">
        <div class="narrow">
            <span class="app-brand"><i class="bi bi-cloud-arrow-up-fill" aria-hidden="true"></i>Uploady</span>

            <?php if (isset($msg)) : ?>
                <h1>Uploady is installed</h1>
                <p class="narrow-text">You can now log in with your admin account.</p>
                <?php if (!$is_database_ready) : ?>
                    <?= $utils->alert('The database is not complete. Open the admin panel to see what is missing.', 'warning', 'exclamation-triangle') ?>
                <?php endif; ?>
                <a class="btn btn-primary btn-lg w-100" href="<?= $utils->siteUrl('/login.php') ?>">Go to Login</a>
            <?php else : ?>
                <h1>Install Uploady</h1>

                <?php if (isset($error)) : ?>
                    <?= $utils->alert($error, 'danger', 'x-circle') ?>
                <?php endif; ?>

                <section class="panel panel-body mb-4">
                    <h2 class="h6">Requirements</h2>
                    <ul class="requirements">
                        <?php foreach ($requirements as [$name, $is_met]) : ?>
                            <li>
                                <i class="bi bi-<?= $is_met ? 'check-circle text-success' : 'x-circle text-danger' ?>" aria-hidden="true"></i>
                                <?= $name ?>
                                <?php if (!$is_met) : ?>
                                    <strong class="text-danger">missing</strong>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </section>

                <form class="panel panel-body" method="post">
                    <h2 class="h6 mb-3">Your admin account</h2>
                    <?= Form::input('username', 'Username', $sent('username'), ['required' => true, 'maxlength' => 15, 'pattern' => '[^@]+', 'autocomplete' => 'username']) ?>
                    <?= Form::input('email', 'Email address', $sent('email'), ['type' => 'email', 'required' => true, 'autocomplete' => 'email']) ?>
                    <?= Form::password('password', 'Password', ['Show password', 'Hide password'], ['required' => true, 'minlength' => 8, 'autocomplete' => 'new-password'], '', 'At least 8 characters') ?>
                    <button class="btn btn-primary btn-lg w-100" type="submit" name="install" <?= $is_ready ? '' : 'disabled' ?>>Install</button>
                </form>
            <?php endif; ?>
        </div>
        </div>
    </main>

    <?php $utils->script('js/site.js'); ?>
</body>

</html>
