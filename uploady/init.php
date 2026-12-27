<?php

// Config files from before v3.1.3 do not have this setting
defined("HASH_FILENAMES") || define("HASH_FILENAMES", true);

$db = new Uploady\Database();
$utils = new Uploady\Utils();
$user = new Uploady\User($db, $utils);
$auth = new Uploady\Auth($db, $utils, $user);
$settings = new Uploady\Settings($db);
$localization = new Uploady\Localization($db);
$role = new Uploady\Role($db, $user);


// The path of the running script inside the project, for example profile/auth.php.
// Access checks must use this and not the URL, because the visitor controls the URL.
$current_script = str_replace('\\', '/', substr((string) realpath($_SERVER['SCRIPT_FILENAME']), strlen(APP_PATH)));

if (ENVIRONMENT != "installation") {
    $st = $settings->getSettings();

    $database_upgrade = new Uploady\DatabaseUpgrade($db);
    $is_database_ready = $database_upgrade->run(
        $st,
        str_starts_with($current_script, 'admin/') && ($_SESSION['user_role'] ?? 0) == 3
    );

    if (ENVIRONMENT == 'development' || ENVIRONMENT == 'testing') {
        $whoops = new \Whoops\Run();
        $whoops->pushHandler(new \Whoops\Handler\PrettyPageHandler());
        $whoops->register();
    }

    // Admins must be able to log in and turn the maintenance mode off
    $maintenance_pages = array(
        'maintenance.php',
        'login.php',
        'auth.php',
        'logout.php',
    );

    if (
        $st['maintenance_mode'] == 1 &&
        !in_array($current_script, $maintenance_pages) &&
        !str_starts_with($current_script, 'admin/') &&
        !str_starts_with($current_script, 'bin/')
    ) {
        $utils->redirect($utils->siteUrl('/maintenance.php'));
    }

    $allowed_pages = array(
        'login.php',
        'signup.php',
        'auth.php',
        'page.php',
        'download.php',
        'activate.php',
        'resend-activation.php',
        'maintenance.php',
        'forgot-password.php',
        'reset.php',
        'expire.php',
        'supported.php',
        'reportabuse.php',
        'actions/reportabuse.php',
        'request.php',
        'actions/upload_request.php',
    );

    $current_url = $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
}
