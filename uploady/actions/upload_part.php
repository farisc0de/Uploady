<?php

include_once '../session.php';

// The parts of several files arrive at the same time, so they must not wait for each other
session_write_close();

(new Uploady\PartUpload($db, $utils, $role, $st, $lang, $_SESSION['user_id'], (int) $_SESSION['user_role']))->run(isset($_SESSION['loggedin']));
