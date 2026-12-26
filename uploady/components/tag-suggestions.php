<?php // Buttons that add a tag to a field. $all_tags: the tags, $tag_field: the id of the field ?>
<?php if ($all_tags) : ?>
    <div class="tag-list tag-suggestions" data-tag-suggestions="<?= $tag_field ?>" hidden>
        <?php foreach ($all_tags as $tag) : ?>
            <button class="tag" type="button" aria-pressed="false"><?= htmlspecialchars($tag, ENT_QUOTES, 'UTF-8') ?></button>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
