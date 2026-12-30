<?php

$url = $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];

if (!strpos($url, 'install.php')) {
    $analytics = $st['analytics_status'];

    if ($analytics == true) {
        $utils->script("https://www.googletagmanager.com/gtag/js?id=" . urlencode($st['analytics_code']), true);

        echo "<script>
    window.dataLayer = window.dataLayer || [];

    function gtag() {
        dataLayer.push(arguments);
    }
    gtag('js', new Date());

    gtag('config', " . json_encode($st['analytics_code'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ");
</script>";
    }
}
