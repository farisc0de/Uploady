<?php

require_once __DIR__ . '/src/start_session.php';

include_once 'config/config.php';

if (isset($_SESSION)) {
    $username = null;
    $data = null;

    if (!isset($_SESSION['user_role'])) {
        $_SESSION['user_role'] = 2;
    }

    // Ensure every session (including anonymous visitors) has a CSRF token so
    // that pre-authentication forms (login, signup, forgot password) can be
    // protected against cross-site request forgery.
    if (!isset($_SESSION['current_ip'])) {
        $_SESSION['current_ip'] = $utils->sanitize($_SERVER['REMOTE_ADDR'] ?? '');
    }

    if (!isset($_SESSION['csrf'])) {
        $auth->generateSessionToken();
    }

    if (isset($_SESSION['loggedin'])) {
        $data = $user->getSessionAccount();

        // The account was deleted or deactivated after the login
        if (!$data) {
            $utils->redirect($utils->siteUrl('/logout.php'));
        }

        $username = $_SESSION['username'] = $data->username;
        $_SESSION['user_id'] = $data->user_id;
        $_SESSION['user_role'] = $data->role;

        // Two Factor Authentication

        if ($data->otp_status && empty($_SESSION['OTP']) && $current_script !== 'auth.php') {
            $utils->redirect($utils->siteUrl("/auth.php"));
        }

        if (isset($_SESSION['isHuman'])) {
            if ($_SESSION['isHuman'] == false) {
                $utils->redirect($utils->siteUrl('/logout.php'));
            }
        }
    }


    if (!isset($_SESSION['user_id'])) {
        $_SESSION["user_id"] = hash("sha256", "user-" . session_id());
    }

    // Public Uploads handling

    if (!isset($_SESSION['loggedin'])) {
        if (!in_array($current_script, $allowed_pages)) {
            if (!$settings->getSettingValue("public_upload")) {
                $utils->redirect($utils->siteUrl('/login.php'));
            }
        }
    }

    if (str_starts_with($current_script, 'profile/')) {
        if (!isset($_SESSION['loggedin'])) {
            $utils->redirect($utils->siteUrl('/login.php'));
        }
    }

    // Refresh session id every 5 minutes

    if (!isset($_SESSION['last_token_refresh'])) {
        $_SESSION['last_token_refresh'] = time();
        session_regenerate_id(true);
    } elseif (time() - $_SESSION['last_token_refresh'] > 300 && !isset($_SESSION['replaced_at'])) {
        $_SESSION['last_token_refresh'] = time();

        // Other requests of the browser can arrive with the old id, for example parts of an
        // upload. If it was deleted, they would get a new session and log the user out
        $_SESSION['replaced_at'] = time();
        session_regenerate_id(false);
        unset($_SESSION['replaced_at']);
    }
}

require_once __DIR__ . '/src/preferences.php';

(new Uploady\RequestGuard($auth, $utils))->check($current_script, $data ?? null, $lang);

if (!empty($is_database_ready)) {
    (new Uploady\Cleanup($db, $utils))->runAfterRequest($st);
}

$page = 'session';
