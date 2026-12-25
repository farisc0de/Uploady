<?php // The left half of the login and signup pages ?>
<div class="auth-side">
    <p class="auth-title"><?= $lang['general']['welcome_title'] ?></p>
    <ul>
        <?php foreach (['expiry', 'preview', 'account'] as $feature) : ?>
            <li><i class="bi bi-check-lg" aria-hidden="true"></i><?= $lang['features'][$feature] ?></li>
        <?php endforeach; ?>
    </ul>
</div>
