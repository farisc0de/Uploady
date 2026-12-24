<?php

// Scripts can't read the cookie, and other websites can't send it with a form
session_start([
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax',
]);
