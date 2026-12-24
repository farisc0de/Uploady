<?php

$fileID = isset($_GET['file_id']) ? $utils->sanitize($_GET['file_id']) : null;

$recaptcha = new Uploady\Recaptcha($settings, 'report_abuse');

$title = $lang["general"]['report_abuse'];
