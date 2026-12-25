<?php

// The PHP web server does not read api/.htaccess, so the rewrite rule is here
if (preg_match('#^/api(/|$)#', $_SERVER['REQUEST_URI'])) {
    chdir($_SERVER['DOCUMENT_ROOT'] . '/api');
    $_SERVER['SCRIPT_FILENAME'] = $_SERVER['DOCUMENT_ROOT'] . '/api/index.php';
    require_once $_SERVER['SCRIPT_FILENAME'];

    return true;
}

// The same for the direct links in .htaccess
if (preg_match('#^/uploads/(?!settings/)[^/]+/[^/?]+(\?|$)#', $_SERVER['REQUEST_URI'])) {
    $_SERVER['SCRIPT_FILENAME'] = $_SERVER['DOCUMENT_ROOT'] . '/file.php';
    require_once $_SERVER['SCRIPT_FILENAME'];

    return true;
}

return false;
