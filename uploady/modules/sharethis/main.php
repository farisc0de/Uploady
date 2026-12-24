<?php

if (strpos($_SERVER['REQUEST_URI'], 'download.php') !== false) {
    $utils->script("https://platform-api.sharethis.com/js/sharethis.js#property=" . urlencode($st['sharethis_code']) . "&product=inline-share-buttons");
}
