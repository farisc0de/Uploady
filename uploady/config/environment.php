<?php

$environment = 'installation';

// An update or a new container replaces this file, but the database still has the
// data of the installer. Do not open the installer again in that case.
if ($environment === 'installation') {
    try {
        $connection = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => 5,
        ]);

        // The installer creates the admin first and the languages last
        $installed = $connection->query(
            'SELECT 1 FROM users, languages WHERE users.role = 3 AND languages.is_active = 1 LIMIT 1'
        )->fetchColumn();

        if ($installed) {
            $environment = 'production';

            // Save it, so the next request does not need to check again. Renaming a
            // copy makes sure that no other request reads a file that is not complete
            $content = preg_replace('/installation/', 'production', file_get_contents(__FILE__), 1);

            if (@file_put_contents(__FILE__ . '.tmp', $content)) {
                @rename(__FILE__ . '.tmp', __FILE__);
            }
        }
    } catch (PDOException $e) {
        // The database is not ready or Uploady is not installed yet
    }

    unset($connection, $installed, $content);
}

define('ENVIRONMENT', $environment);
ini_set("memory_limit", "1024M");

switch (ENVIRONMENT) {
    case 'development':
        error_reporting(-1);
        ini_set("display_errors", 1);
        break;
    case 'testing':
    case 'production':
        ini_set('display_errors', 0);
        error_reporting(E_ALL & ~E_NOTICE & ~E_DEPRECATED & ~E_USER_NOTICE & ~E_USER_DEPRECATED);
        break;
    case 'installation':
        $url = $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
        $c =  (strpos($url, 'install.php'));
        if ($c == false) {
            header('Location: ' . SITE_URL . '/install.php');
            exit;
        }
        break;
    default:
        header("HTTP/1.1 503 Service Unavailable.", true, 503);
        echo "The application environment is not set correctly";
        exit;
        break;
}
