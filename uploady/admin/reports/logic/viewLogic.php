<?php

$handler = new Uploady\Handler\UploadHandler($db);
$reports = new Uploady\Reports($db);

$is_closed = ($_GET['status'] ?? '') === 'closed';
$count_open = $reports->countOpen();
$count_closed = $reports->countClosed();

$per_page = $is_closed ? 25 : 10;
$total = $is_closed ? $count_closed : $count_open;
$page_number = min(max(1, (int) (is_string($_GET['page'] ?? null) ? $_GET['page'] : 1)), max(1, (int) ceil($total / $per_page)));
$offset = ($page_number - 1) * $per_page;

$closed_reports = $is_closed ? $reports->getClosed($per_page, $offset) : [];
$reported_files = $is_closed ? [] : $reports->getOpen($per_page, $offset);

$report_types = [
    'copyright' => $lang['general']['copyright_violation'],
    'illegal' => $lang['general']['illegal_content'],
    'harmful' => $lang['general']['harmful_content'],
    'other' => $lang['admin']['type_other'],
];
