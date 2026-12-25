<?php

$pages = array_column((new Uploady\Page($db, $localization))->getAll(), 'slug', 'id');
$languages = array_column($localization->getActiveLanguages(), 'language', 'id');
