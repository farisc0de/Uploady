<?php

$upload = new \Uploady\Handler\UploadHandler($db);

$count_users = $user->countAll();
$count_files = $upload->countFiles();
$used_storage = Uploady\FileTypes::sizeText((new Uploady\Storage($db, $utils))->getTotal());
$count_downloads = $upload->getDownloadsTotal();
$count_new_files = $upload->countSince(7);

$days = Uploady\UploadChart::parsePeriod($_GET['days'] ?? null);
$chart = new Uploady\UploadChart($upload, $days);
$countries = $upload->countPerCountry($chart->getStart());
$country_names = $upload->getCountries();

$latest_files = $upload->getFiltered(
    ['search' => '', 'type' => '', 'user_id' => '', 'sort' => 'uploaded', 'order' => 'desc'],
    6,
    0
);
$latest_users = $user->getFiltered(
    ['search' => '', 'role' => 0, 'status' => '', 'sort' => 'newest', 'order' => 'desc'],
    6,
    0
);

// Problems that an admin should know about: [text, address of the page that solves it,
// text of the link]
$notices = [];
$count_reports = (new Uploady\Reports($db))->countOpen();

if ($count_reports > 0) {
    $notices[] = ["{$lang['admin']['notice_reports']}: {$count_reports}", '/admin/reports/view.php', $lang['admin']['show_reports']];
}

if ($st['maintenance_mode'] == 1) {
    $notices[] = [$lang['admin']['notice_maintenance'], '/admin/settings/view.php#access', $lang['admin']['open_settings']];
}

if ($st['virus_scanner'] == 1 && !(new Uploady\VirusScanner())->isAvailable()) {
    $notices[] = [$lang['admin']['notice_scanner'], '/admin/settings/view.php#access', $lang['admin']['open_settings']];
}
