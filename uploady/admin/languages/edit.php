<?php
include_once '../session.php';
include_once 'logic/editLogic.php';

use Uploady\Form;

$page_title = $utils->html($edited_language->language);
$page_text = $lang['admin']['edit_language_text'];
$page_parent = ['/admin/languages/view.php', $lang['admin']['languages']];
$action = $utils->siteUrl('/admin/languages/actions/edit.php');

include_once '../components/layout-header.php';
?>

<form class="panel panel-bar mb-4" method="post" action="<?= $action ?>">
    <?= $utils->input('csrf', $_SESSION['csrf']); ?>
    <input type="hidden" name="lang" value="<?= $edited_language->language_code ?>">
    <label for="direction"><?= $lang['admin']['direction'] ?></label>
    <div>
        <select class="form-select" id="direction" name="direction">
            <?php foreach (['ltr', 'rtl'] as $option) : ?>
                <option value="<?= $option ?>" <?= $edited_language->language_direction === $option ? 'selected' : '' ?>><?= $lang['admin']["direction_{$option}"] ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <button class="btn btn-default" type="submit" name="update_direction"><?= $lang['admin']['save'] ?></button>
</form>

<ul class="nav nav-underline tabs">
    <?php foreach (array_keys($english) as $option) : ?>
        <li class="nav-item">
            <a class="nav-link <?= $option === $group ? 'active' : '' ?>" <?= $option === $group ? 'aria-current="page"' : '' ?> href="<?= $page_url(['group' => $option]) ?>"><?= $lang['admin']["group_{$option}"] ?? $option ?></a>
        </li>
    <?php endforeach; ?>
</ul>

<form class="panel" method="post" action="<?= $action ?>">
    <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
    <input type="hidden" name="lang" value="<?= $edited_language->language_code ?>">

    <div class="panel-bar">
        <div class="search flex-grow-1">
            <i class="bi bi-search" aria-hidden="true"></i>
            <label class="visually-hidden" for="text-filter"><?= $lang['admin']['search_texts'] ?></label>
            <input class="form-control" type="search" id="text-filter" placeholder="<?= $lang['admin']['search_texts'] ?>" data-filter="#texts">
        </div>
    </div>

    <div class="panel-body" id="texts" dir="<?= $edited_language->language_direction ?>">
        <?php foreach ($texts[$group] ?? [] as $key => $value) : ?>
            <?php
            // The original text explains what has to be translated
            $original = $code === 'en' ? $key : $utils->html($english[$group][$key] ?? $key);
            echo mb_strlen($value) > 90
                ? Form::textarea("{$group}_{$key}", $original, $value, ['rows' => 2])
                : Form::input("{$group}_{$key}", $original, $value);
            ?>
        <?php endforeach; ?>
    </div>

    <div class="save-bar">
        <button class="btn btn-primary" type="submit" name="update_<?= $group ?>"><?= $lang['admin']['save'] ?></button>
    </div>
</form>

<?php include_once '../components/layout-footer.php'; ?>
