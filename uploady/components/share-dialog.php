<?php

// Used if the browser has no share menu. These are only links, so the other websites
// do not learn anything before the visitor selects one of them.
// js/site.js replaces {link} and {text}

$share_targets = [
    ['WhatsApp', 'whatsapp', 'https://wa.me/?text={text}%20{link}'],
    ['Telegram', 'telegram', 'https://t.me/share/url?url={link}&text={text}'],
    ['X', 'twitter-x', 'https://x.com/intent/post?url={link}&text={text}'],
    ['Facebook', 'facebook', 'https://www.facebook.com/sharer/sharer.php?u={link}'],
    ['LinkedIn', 'linkedin', 'https://www.linkedin.com/sharing/share-offsite/?url={link}'],
    [$lang['general']['email_short'], 'envelope', 'mailto:?subject={text}&body={link}'],
];
?>
<div class="modal fade" id="share-dialog" tabindex="-1" aria-labelledby="share-title" aria-hidden="true" data-default-text="<?= $lang['general']['share_default_text'] ?>">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="h5 mb-0" id="share-title"><?= $lang['general']['share'] ?></h2>
                <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="<?= $lang['admin']['close'] ?>"></button>
            </div>
            <div class="modal-body">
                <p class="share-name" data-share-name></p>
                <ul class="share-targets">
                    <?php foreach ($share_targets as [$share_name, $share_icon, $share_url]) : ?>
                        <li>
                            <a href="#" data-share-url="<?= $utils->html($share_url) ?>" <?= $share_icon === 'envelope' ? '' : 'target="_blank" rel="noopener noreferrer"' ?>>
                                <i class="bi bi-<?= $share_icon ?>" aria-hidden="true"></i><?= $share_name ?>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <label class="form-label" for="share-link"><?= $lang['general']['share_file'] ?></label>
                <div class="input-row">
                    <input class="form-control" type="text" id="share-link" readonly dir="ltr">
                    <button class="btn btn-default" type="button" data-copy-from="share-link" data-copied="<?= $lang['general']['copied'] ?>">
                        <i class="bi bi-copy me-1" aria-hidden="true"></i><span data-label><?= $lang['general']['copy'] ?></span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
