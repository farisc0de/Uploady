<?php

namespace Uploady;

/**
 * Check every request that can change something before its code runs
 *
 * session.php and admin/session.php call it, so it protects a new action without any code
 * in it. An action needs a login and a form token if it is not in one of the lists here.
 *
 * @package Uploady
 * @version 3.0.x
 * @author fariscode <farisksa79@gmail.com>
 * @license MIT
 * @link https://github.com/farisc0de/Uploady
 */
class RequestGuard
{
    /**
     * Actions for visitors without an account. They check what a visitor may change
     */
    private const GUEST_ACTIONS = [
        'actions/upload_file.php', 'actions/upload_part.php', 'actions/delete_file.php', 'actions/update_file.php',
        'actions/reportabuse.php', 'actions/upload_request.php',
    ];

    /**
     * Actions that are used by scripts, so an error is sent as JSON
     */
    private const JSON_ACTIONS = [
        'actions/upload_file.php', 'actions/upload_part.php', 'actions/delete_file.php', 'actions/update_file.php',
        'actions/upload_request.php', 'admin/custom/actions/save.php', 'admin/settings/actions/test_email.php',
    ];

    /**
     * Pages with their own form. They check the token themselves and show the error in the
     * form. The password reset and the 2FA code have no token, because they need a secret
     * that other websites do not know
     */
    private const FORM_PAGES = [
        'login.php', 'signup.php', 'forgot-password.php', 'resend-activation.php', 'reset.php', 'auth.php',
        'download.php', 'delete.php', 'request.php', 'admin/roles/new.php',
    ];

    /**
     * Pages that show the result of an action. The other ones are found by their folder.
     * Fields of the form are in braces
     */
    private const RESULT_PAGES = [
        'actions/comment.php' => '/download.php?file_id={file_id}#comments',
        'actions/update_file.php' => '/edit.php?file_id={file_id}',
        'actions/reportabuse.php' => '/reportabuse.php?file_id={fileid}',
        'admin/files/actions/unblock.php' => '/admin/files/blocked.php',
        'profile/actions/auth.php' => '/profile/auth.php',
        'profile/actions/delete.php' => '/profile/my_files.php',
        'profile/actions/tag.php' => '/profile/my_files.php',
        'profile/actions/request.php' => '/profile/requests.php',
    ];

    /**
     * Pages that use another name for the message about the token
     */
    private const MESSAGES = ['actions/comment.php' => 'csrf_error', 'actions/update_file.php' => 'csrf_error'];

    /**
     * Request guard class constructor
     *
     * @param \Uploady\Auth $auth
     *  An object from the Auth class
     * @param \Uploady\Utils $utils
     *  An object from the Utils class
     * @return void
     */
    public function __construct(private $auth, private $utils)
    {
    }

    /**
     * Stop the request if it is not allowed
     *
     * @param string $script
     *  The path of the script, for example profile/actions/tag.php
     * @param object|null $account
     *  The account that is logged in
     * @param array $lang
     *  The texts of the language
     * @return void
     */
    public function check($script, $account, array $lang): void
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        if (!preg_match('#(^|/)actions/[^/]+$#', $script)) {
            if (!in_array($method, ['GET', 'HEAD'], true) && !in_array($script, self::FORM_PAGES, true)) {
                $this->stop(405, $lang['general']['csrf_error']);
            }

            return;
        }

        if (!$account && !in_array($script, self::GUEST_ACTIONS, true)) {
            $this->utils->redirect($this->utils->siteUrl('/login.php'));
        }

        if (str_starts_with($script, 'admin/') && ($account->role ?? null) != 3) {
            $this->utils->redirect($this->utils->siteUrl('/index.php'));
        }

        if ($method !== 'POST') {
            $this->isJson($script)
                ? $this->stop(405, $lang['general']['csrf_error'])
                : $this->utils->redirect($this->resultPage($script));
        }

        // PHP ignores the fields of such a request. The action explains this to the user
        if (in_array($script, ['actions/upload_file.php', 'actions/upload_part.php', 'actions/upload_request.php'], true) && FileTypes::isRequestTooLarge()) {
            return;
        }

        if (!$this->auth->checkToken($_POST['csrf'] ?? '', $_SESSION['csrf'] ?? '')) {
            $this->isJson($script)
                ? $this->stop(403, $lang['general']['csrf_error'])
                : $this->utils->redirect($this->resultPage($script, self::MESSAGES[$script] ?? 'csrf'));
        }
    }

    /**
     * Check if the answer has to be JSON
     *
     * @param string $script
     *  The path of the action
     * @return bool
     *  Return false if the browser opens the answer as a page
     */
    private function isJson($script): bool
    {
        return in_array($script, self::JSON_ACTIONS, true) && ($_SERVER['HTTP_SEC_FETCH_MODE'] ?? '') !== 'navigate';
    }

    /**
     * Get the address of the page that shows the result of an action
     *
     * @param string $script
     *  The path of the action
     * @param string|null $message
     *  The name of the message
     * @return string
     */
    private function resultPage($script, $message = null): string
    {
        $page = self::RESULT_PAGES[$script] ?? match (true) {
            str_starts_with($script, 'admin/') => '/' . dirname($script, 2) . '/view.php',
            str_starts_with($script, 'profile/') => '/profile/account.php',
            default => '/index.php',
        };

        $page = preg_replace_callback(
            '/\{(\w+)\}/',
            fn($field) => urlencode(is_string($_POST[$field[1]] ?? null) ? $_POST[$field[1]] : ''),
            $page
        );

        [$address, $anchor] = explode('#', $page) + [1 => null];

        if ($message !== null) {
            $address .= (str_contains($address, '?') ? '&' : '?') . "msg={$message}";
        }

        return $this->utils->siteUrl($address . ($anchor === null ? '' : "#{$anchor}"));
    }

    /**
     * Send an error and stop
     *
     * @param int $status
     *  The HTTP status
     * @param string $message
     *  The text
     * @return never
     */
    private function stop(int $status, $message): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');

        // The scripts of the website use different names
        echo json_encode(['status' => 'error', 'sent' => false, 'error' => $message, 'message' => $message]);
        exit;
    }
}
