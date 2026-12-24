<?php

if ($st['sharethis_status'] == true && $current_script === 'download.php') {
    $utils->script("https://platform-api.sharethis.com/js/sharethis.js#property=" . urlencode($st['sharethis_code']) . "&product=inline-share-buttons");
}
