<?php

// The charts of the dashboard. js/dashboard.js replaces them if another period is selected

$total_uploads = $chart->getTotal('files');
$bars = $chart->getBars();
// Only some bars have a text, so the texts do not overlap
$label_step = (int) ceil(count($bars) / 7);
$files_url = fn($filters) => $utils->siteUrl('/admin/files/view.php?' . $utils->html(http_build_query($filters)));
$formats = [
    'files' => fn($value) => number_format($value),
    'bytes' => fn($value) => Uploady\FileTypes::sizeText($value),
];
$scales = ['files' => $chart->getScale('files'), 'bytes' => $chart->getScale('bytes')];
$percent = fn($value, $metric) => round($value / end($scales[$metric]) * 100, 2);
?>
<div data-charts>
    <div class="chart-head">
        <h2 class="h5 mb-0"><?= $lang['admin']['statistics'] ?></h2>
        <nav class="segments" aria-label="<?= $lang['admin']['chart_period'] ?>">
            <?php foreach (Uploady\UploadChart::PERIODS as $option) : ?>
                <a href="?days=<?= $option ?>" data-period <?= $option === $days ? 'aria-current="true"' : '' ?>><?= $option === 365 ? $lang['admin']['chart_months'] : str_replace('{days}', $option, $lang['admin']['days']) ?></a>
            <?php endforeach; ?>
        </nav>
    </div>

    <div class="split split-wide">
        <section class="panel">
            <div class="panel-bar">
                <h3 class="h6 mb-0" id="chart-title"><?= $lang['admin']['chart_uploads'] ?></h3>
                <span class="text-secondary number me-auto"><?= number_format($total_uploads) ?> &middot; <span dir="ltr"><?= $formats['bytes']($chart->getTotal('bytes')) ?></span></span>
                <div class="segments" role="group" aria-label="<?= $lang['admin']['chart_show'] ?>" data-metrics hidden>
                    <button type="button" data-metric="files" aria-pressed="true"><?= $lang['admin']['files'] ?></button>
                    <button type="button" data-metric="bytes" aria-pressed="false"><?= $lang['admin']['chart_size'] ?></button>
                </div>
            </div>

            <?php if ($total_uploads === 0) : ?>
                <?= $empty('bar-chart', $lang['admin']['chart_empty']) ?>
            <?php else : ?>
                <div class="panel-body">
                    <div class="chart" data-chart="files">
                        <?php foreach ($scales as $metric => $lines) : ?>
                            <div class="chart-lines" data-lines="<?= $metric ?>" aria-hidden="true">
                                <?php foreach ($lines as $value) : ?>
                                    <span style="bottom: <?= $percent($value, $metric) ?>%"><span class="number"><span dir="ltr"><?= $formats[$metric]($value) ?></span></span></span>
                                <?php endforeach; ?>
                            </div>
                        <?php endforeach; ?>

                        <div class="chart-bars" role="group" aria-labelledby="chart-title">
                            <?php foreach ($bars as $i => $bar) : ?>
                                <?php
                                $dates = implode(' – ', array_unique([$bar['from'], $bar['to']]));
                                $files = str_replace('{count}', number_format($bar['files']), $lang['admin']['chart_files']);
                                $size = $formats['bytes']($bar['bytes']);
                                $position = count($bars) - 1 - $i;
                                ?>
                                <a class="chart-bar" href="<?= $files_url(['from' => $bar['from'], 'to' => $bar['to']]) ?>" data-dates="<?= $dates ?>" data-files="<?= $files ?>" data-size="<?= $size ?>" aria-label="<?= "{$dates}: {$files}, {$size}" ?>" style="--files: <?= $percent($bar['files'], 'files') ?>%; --bytes: <?= $percent($bar['bytes'], 'bytes') ?>%">
                                    <span class="chart-value"></span>
                                    <?php if ($position % $label_step === 0) : ?>
                                        <span class="chart-label number <?= intdiv($position, $label_step) % 2 ? 'chart-label-wide' : '' ?>" dir="ltr" aria-hidden="true"><?= $bar['label'] ?></span>
                                    <?php endif; ?>
                                </a>
                            <?php endforeach; ?>
                        </div>

                        <div class="chart-tip" data-tip aria-hidden="true" hidden><strong class="number" dir="ltr"></strong><span></span><span class="number"><span dir="ltr"></span></span></div>
                    </div>
                </div>
            <?php endif; ?>
        </section>

        <section class="panel">
            <div class="panel-bar">
                <h3 class="h6 mb-0"><?= $lang['admin']['chart_countries'] ?></h3>
            </div>
            <?php if (!$countries) : ?>
                <?= $empty('geo-alt', $lang['admin']['no_countries']) ?>
            <?php else : ?>
                <ul class="meter-list">
                    <?php foreach (array_slice($countries, 0, 6, true) as $code => $count) : ?>
                        <li>
                            <a href="<?= $files_url(['country' => $code, 'from' => $chart->getStart(), 'to' => $chart->getEnd()]) ?>">
                                <span><?= $utils->html($country_names[$code]) ?></span>
                                <span class="number text-secondary"><?= number_format($count) ?> &middot; <span dir="ltr"><?= round($count / max(1, $total_uploads) * 100) ?>%</span></span>
                                <span class="meter"><span style="width: <?= round($count / max($countries) * 100, 1) ?>%"></span></span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </div>
</div>
