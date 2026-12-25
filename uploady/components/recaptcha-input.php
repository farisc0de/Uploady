<?php if ($recaptcha->isEnabled()) : ?>
    <?= $recaptcha->input(); ?>
    <p class="form-text"><i class="bi bi-shield-check me-1" aria-hidden="true"></i><?= $lang['general']['protected_by_recaptcha'] ?></p>
<?php endif; ?>
