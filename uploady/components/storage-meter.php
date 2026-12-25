<?php // The used space. $storage: a summary of the Storage class ?>
<div class="storage" data-storage data-full="<?= $storage['percent'] >= 90 ? '1' : '' ?>">
    <span class="number" data-storage-text id="storage-text"><?= $storage['text'] ?></span>
    <?php if ($storage['free'] !== null) : ?>
        <progress max="100" value="<?= $storage['percent'] ?>" aria-labelledby="storage-text"></progress>
    <?php endif; ?>
</div>
