<?php if ($captcha->isEnabled()) : ?>
    <?= $captcha->input($language, $theme) ?>
    <?php if ($captcha->isInvisible()) : ?>
        <p class="form-text"><i class="bi bi-shield-check me-1" aria-hidden="true"></i><?= $lang['general']['protected_by_recaptcha'] ?></p>
    <?php endif; ?>
<?php endif; ?>
