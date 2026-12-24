<?php

// PHP sends the emails to this script, so the tests can read them
$folder = getenv('UPLOADY_TEST_MAILS');

$mail = stream_get_contents(STDIN);

if (stripos($mail, 'Content-Transfer-Encoding: quoted-printable') !== false) {
    $mail = quoted_printable_decode($mail);
}

file_put_contents(sprintf('%s/%d-%s.eml', $folder, hrtime(true), bin2hex(random_bytes(4))), $mail);
