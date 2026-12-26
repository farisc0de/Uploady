<?php

// Functions for the tables of the website and the admin panel. $filters, $page_url, $lang and $utils
// have to be set before

// A heading that sorts the table
$heading = function ($column, $text) use (&$filters, $page_url) {
    $is_sorted = $filters['sort'] === $column;
    $is_ascending = $filters['order'] === 'asc';

    return sprintf(
        '<th scope="col"%s><a href="%s">%s%s</a></th>',
        $is_sorted ? ' aria-sort="' . ($is_ascending ? 'ascending' : 'descending') . '"' : '',
        $page_url(['sort' => $column, 'order' => $is_sorted && $is_ascending ? 'desc' : 'asc', 'page' => 1]),
        $text,
        $is_sorted ? ' <i class="bi bi-arrow-' . ($is_ascending ? 'up' : 'down') . '" aria-hidden="true"></i>' : ''
    );
};

// The checkbox of a row. $title is read by screen readers
$row_check = fn($name, $value, $title, $is_disabled = false) => sprintf(
    '<td class="cell-check">
        <input class="form-check-input row-check" type="checkbox" id="row_%2$s" name="%1$s[]" value="%2$s"%4$s>
        <label class="visually-hidden" for="row_%2$s">%3$s</label>
    </td>',
    $name,
    $utils->html($value),
    $utils->html($title),
    $is_disabled ? ' disabled' : ''
);

$check_all = '<th class="cell-check" scope="col">
    <input class="form-check-input check-all" type="checkbox" id="check-all">
    <label class="visually-hidden" for="check-all">' . $lang['general']['select_all'] . '</label>
</th>';

// The menu of a row. $links: [address, icon, text], $delete_value: value of its checkbox,
// $button: HTML of a button next to the menu, $item: HTML of another menu item
$row_menu = function ($title, $links, $delete_value = null, $button = '', $item = '') use ($utils, $lang) {
    $items = '';

    foreach ($links as [$url, $icon, $text]) {
        $items .= sprintf(
            '<li><a class="dropdown-item" href="%s"><i class="bi bi-%s" aria-hidden="true"></i>%s</a></li>',
            $url,
            $icon,
            $text
        );
    }

    $items .= $item;

    if ($delete_value !== null) {
        $items .= sprintf(
            '<li><button class="dropdown-item text-danger" type="button" data-only="%s" data-bs-toggle="modal" data-bs-target="#delete-dialog">
                <i class="bi bi-trash" aria-hidden="true"></i>%s
            </button></li>',
            $utils->html($delete_value),
            $lang['general']['delete']
        );
    }

    return sprintf(
        '<td class="cell-actions">
            %s
            <div class="dropdown d-inline-block">
                <button class="btn btn-icon" type="button" data-bs-toggle="dropdown" data-bs-popper-config=\'{"strategy":"fixed"}\' aria-expanded="false">
                    <i class="bi bi-three-dots" aria-hidden="true"></i>
                    <span class="visually-hidden">%s: %s</span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end">%s</ul>
            </div>
        </td>',
        $button,
        $lang['general']['actions'],
        $utils->html($title),
        $items
    );
};

// Shown above the table when rows are selected. $selection_buttons: HTML of more buttons
$selection_bar = '<div class="panel-bar justify-content-between" data-selection hidden>
    <span class="me-auto"><strong class="number" data-count>0</strong> ' . $lang['admin']['selected'] . '</span>
    ' . ($selection_buttons ?? '') . '
    <button class="btn btn-danger" type="button" data-bs-toggle="modal" data-bs-target="#delete-dialog">
        <i class="bi bi-trash me-2" aria-hidden="true"></i>' . $lang['general']['delete'] . '
    </button>
</div>';

// Asks before something is deleted. It has to be inside of the form that deletes
$delete_dialog = fn($title, $text) => '<div class="modal fade" id="delete-dialog" tabindex="-1" aria-labelledby="delete-dialog-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-body p-4">
                <h2 class="h5" id="delete-dialog-title">' . $title . '</h2>
                <p class="mb-0 text-secondary">' . $text . '</p>
            </div>
            <div class="modal-footer">
                <button class="btn btn-default" type="button" data-bs-dismiss="modal">' . $lang['admin']['cancel'] . '</button>
                <button class="btn btn-danger" type="submit">' . $lang['general']['delete'] . '</button>
            </div>
        </div>
    </div>
</div>';

$empty = fn($icon, $text) => '<div class="empty"><i class="bi bi-' . $icon . '" aria-hidden="true"></i>' . $text . '</div>';

// Numbers with units and dates have the same order in right-to-left languages
$ltr = fn($value) => (string) $value === '' ? '' : '<span dir="ltr">' . $utils->html($value) . '</span>';
// Shows if a file is blocked or has a password
$file_tags = fn($file) => ($file->is_banned ? '<span class="tag tag-danger ms-1">' . $lang['admin']['blocked'] . '</span>' : '')
    . (isset(json_decode($file->file_settings, true)['password'])
        ? '<i class="bi bi-lock ms-2 text-secondary" title="' . $lang['general']['has_password'] . '" aria-hidden="true"></i><span class="visually-hidden">' . $lang['general']['has_password'] . '</span>'
        : '');

// The tags of a file. They are links that filter the table
$tag_links = fn($file) => implode('', array_map(
    fn($tag) => '<a class="tag" href="' . $page_url(['tag' => $tag, 'page' => 1, 'msg' => '']) . '"><bdi>' . htmlspecialchars($tag, ENT_QUOTES, 'UTF-8') . '</bdi></a>',
    Uploady\Tags::get($file)
));

// The number of comments with a link to them. $comment_counts: result of Comments::count
$comment_link = fn($file, $file_page) => isset($comment_counts[$file->file_id]) && Uploady\Comments::isEnabled($file, $st)
    ? sprintf(
        '<a class="comment-count number" href="%1$s#comments" title="%2$s"><i class="bi bi-chat-left-text" aria-hidden="true"></i>%3$d<span class="visually-hidden"> %2$s</span></a>',
        $file_page,
        $lang['general']['comments'],
        $comment_counts[$file->file_id]
    )
    : '';

$date = fn($value) => $value ? $ltr(date('Y-m-d H:i', strtotime($value))) : '';
