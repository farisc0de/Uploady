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
    } else {
        if (time() - $_SESSION['last_token_refresh'] > 300) {
            $_SESSION['last_token_refresh'] = time();
            session_regenerate_id(true);
        }
    }
}

$language = $_GET['lang'] ?? $localization->getLanguage();
$language_row = is_string($language) ? $localization->getLanguageByCode($language) : false;

// The file of a language can be missing, for example after an update
if (
    !$language_row ||
    !$language_row->is_active ||
    !$localization->loadLangauge($language_row->language_code)
) {
    $language_row = $localization->getLanguageByCode('en');
}

$language = $language_row->language_code ?? 'en';
$direction = $language_row->language_direction ?? 'ltr';
$theme = $_GET['theme'] ?? $_SESSION['theme'] ?? 'light';

$dir = "dir=\"{$direction}\" lang=\"{$language}\"";

if ($theme == 'dark') {
    $_SESSION['theme'] = 'dark';
    $theme = 'dark';
} else {
    $_SESSION['theme'] = 'light';
    $theme = 'light';
}

$localization->setLanguage($language);
$lang = $localization->loadLangauge($localization->getLanguage());

$page = 'session';
