<?php

if ($captcha->isEnabled()) {
    foreach ($captcha->getScripts() as $captcha_script) {
        $utils->script($captcha_script);
    }
}
