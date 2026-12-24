<?php if ($recaptcha->isEnabled()) : ?>
    <script src="https://www.google.com/recaptcha/api.js?render=<?= urlencode($settings->getSettingValue('recaptcha_site_key')); ?>"></script>
    <?php $utils->script('js/recaptcha.js'); ?>
<?php endif; ?>
