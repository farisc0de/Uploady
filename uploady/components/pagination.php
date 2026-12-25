<?php

// The number of results and the links to the other pages of a table.
// $total: all results, $page_number: this page, $per_page: results on a page

$last_page = max(1, (int) ceil($total / $per_page));
$first_result = ($page_number - 1) * $per_page + 1;

// The first, the last and the closest pages. The other ones are replaced by dots
$page_numbers = array_filter(
    range(1, $last_page),
    fn($number) => $number === 1 || $number === $last_page || abs($number - $page_number) <= 1
);
$previous_number = 0;
?>
<div class="panel-bar justify-content-between">
    <span class="text-secondary small number">
        <?= strtr($lang['admin']['results'], ['{from}' => $first_result, '{to}' => min($total, $first_result + $per_page - 1), '{total}' => $total]) ?>
    </span>

    <?php if ($last_page > 1) : ?>
        <nav aria-label="<?= $lang['admin']['pagination'] ?>">
            <ul class="pagination mb-0">
                <li class="page-item <?= $page_number === 1 ? 'disabled' : '' ?>">
                    <a class="page-link" href="<?= $page_url(['page' => max(1, $page_number - 1)]) ?>" aria-label="<?= $lang['admin']['previous_page'] ?>">
                        <i class="bi bi-chevron-<?= $direction === 'rtl' ? 'right' : 'left' ?>" aria-hidden="true"></i>
                    </a>
                </li>
                <?php foreach ($page_numbers as $number) : ?>
                    <?php if ($number > $previous_number + 1) : ?>
                        <li class="page-item disabled"><span class="page-link">&hellip;</span></li>
                    <?php endif; ?>
                    <li class="page-item <?= $number === $page_number ? 'active' : '' ?>">
                        <a class="page-link number" href="<?= $page_url(['page' => $number]) ?>" <?= $number === $page_number ? 'aria-current="page"' : '' ?>><?= $number ?></a>
                    </li>
                    <?php $previous_number = $number; ?>
                <?php endforeach; ?>
                <li class="page-item <?= $page_number === $last_page ? 'disabled' : '' ?>">
                    <a class="page-link" href="<?= $page_url(['page' => min($last_page, $page_number + 1)]) ?>" aria-label="<?= $lang['admin']['next_page'] ?>">
                        <i class="bi bi-chevron-<?= $direction === 'rtl' ? 'left' : 'right' ?>" aria-hidden="true"></i>
                    </a>
                </li>
            </ul>
        </nav>
    <?php endif; ?>
</div>
