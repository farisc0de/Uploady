<?php
require_once  '../../session.php';

if ($_SERVER['REQUEST_METHOD'] == "POST") {
    $status = null;
    $settings = new Uploady\Settings($db);
    $settings_folder = APP_PATH . UPLOAD_FOLDER . '/settings';
    $upload = new \Farisc0de\PhpFileUploading\Upload(new \Farisc0de\PhpFileUploading\Utility());

    // Only switches are recorded with their value, because other settings can be secret
    $log_changes = function () use ($db, $st, $settings, $data) {
        $new_settings = $settings->getSettings();
        $hidden = array_filter(array_keys($new_settings), fn($key) => !str_ends_with($key, '_status') && !in_array($key, [
            'public_upload', 'disable_signup', 'virus_scanner', 'maintenance_mode', 'log_days', 'brand_color'
        ], true));
        $changes = Uploady\ActivityLog::compare($st, $new_settings, $hidden);

        if ($changes) {
            (new Uploady\ActivityLog($db))->add('settings_updated', $data, '', $changes);
        }
    };

    if ($auth->checkToken($_POST['csrf'], $_SESSION['csrf']) == false) {
        $status = "csrf";
    } else {

        if (isset($_POST['delete_logo'])) {
            $settings->updateSettings(
                [
                    "website_logo" => ""
                ]
            );
            $status = "settings_updated";
            $log_changes();
            $utils->redirect("view.php?msg=" . $utils->sanitize($status));
        }

        if (isset($_POST['delete_favicon'])) {
            $settings->updateSettings(
                [
                    "website_favicon" => ""
                ]
            );
            $status = "settings_updated";
            $log_changes();
            $utils->redirect("view.php?msg=" . $utils->sanitize($status));
        }

        if (isset($_FILES['website_logo']) && $_FILES['website_logo']['error'] == UPLOAD_ERR_OK) {
            // It does not exist if the upload folder is an empty directory of a Docker host
            is_dir($settings_folder) || mkdir($settings_folder, 0755, true);

            $upload->setSiteUrl(SITE_URL);

            $upload->setUploadFolder([
                "folder_name" => UPLOAD_FOLDER . "/settings",
                "folder_path" => $settings_folder,
            ]);

            $upload->enableProtection();

            $upload->setSizeLimit("1 GB");

            $upload->setUpload(new Farisc0de\PhpFileUploading\File($_FILES['website_logo'], new \Farisc0de\PhpFileUploading\Utility()));

            if ($upload->checkIfNotEmpty()) {

                $upload->hashName();

                if ($upload->checkSize()) {
                    if (
                        $upload->checkForbidden() &&
                        $upload->checkExtension() &&
                        $upload->checkMime()
                    ) {
                        if ($upload->upload()) {
                            $settings->updateSettings([
                                "website_logo" => $upload->generateDirectDownloadLink()
                            ]);
                        }
                    }
                }
            }
        }

        if (isset($_FILES['website_favicon']) && $_FILES['website_favicon']['error'] == UPLOAD_ERR_OK) {
            // It does not exist if the upload folder is an empty directory of a Docker host
            is_dir($settings_folder) || mkdir($settings_folder, 0755, true);

            $upload->setSiteUrl(SITE_URL);

            $upload->setUploadFolder([
                "folder_name" => UPLOAD_FOLDER . "/settings",
                "folder_path" => $settings_folder,
            ]);

            $upload->enableProtection();

            $upload->setSizeLimit("1 GB");

            $upload->setUpload(new Farisc0de\PhpFileUploading\File($_FILES['website_favicon'], new \Farisc0de\PhpFileUploading\Utility()));

            if ($upload->checkIfNotEmpty()) {

                $upload->hashName();

                if ($upload->checkSize()) {
                    if (
                        $upload->checkForbidden() &&
                        $upload->checkExtension() &&
                        $upload->checkMime()
                    ) {
                        if ($upload->upload()) {
                            $settings->updateSettings([
                                "website_favicon" => $upload->generateDirectDownloadLink()
                            ]);
                        }
                    }
                }
            }
        }

        unset($_FILES['website_logo']);

        // Technical values must be stored verbatim: HTML-encoding them (as esc()
        // does) corrupts SMTP passwords, API keys, embed codes and URLs that
        // contain characters like & < > " '. These fields are escaped at their
        // HTML output points instead. All other (free-text) fields keep being
        // sanitized before storage.
        $verbatim_keys = [
            'smtp_host', 'smtp_username', 'smtp_password', 'smtp_port', 'smtp_security',
            'recaptcha_site_key', 'recaptcha_secret_key',
            'adsense_client_code', 'analytics_code', 'sharethis_code',
            'twitter_link', 'instagram_link', 'linkedin_link', 'github_link',
        ];

        $incoming = $_POST;
        unset($incoming['csrf'], $incoming['delete_logo'], $incoming['delete_favicon']);

        $verbatim = [];
        $sanitizable = [];

        foreach ($incoming as $key => $value) {
            if (in_array($key, $verbatim_keys, true)) {
                $verbatim[$key] = is_string($value) ? trim($value) : $value;
            } else {
                $sanitizable[$key] = $value;
            }
        }

        $sanitizable = $utils->esc($sanitizable) ?: [];

        if (isset($_POST['brand_color'])) {
            if (!Uploady\BrandColor::isValid($_POST['brand_color'])) {
                $log_changes();
                $utils->redirect($utils->siteUrl('/admin/settings/view.php?msg=error'));
            }

            // An empty value follows the design if its color is changed in a later version
            $color = strtolower($_POST['brand_color']);
            $sanitizable['brand_color'] = $color === Uploady\BrandColor::DEFAULT ? '' : $color;
        }

        if (isset($_POST['owner_email']) && !filter_var($_POST['owner_email'], FILTER_VALIDATE_EMAIL)) {
            $log_changes();
            $utils->redirect($utils->siteUrl('/admin/settings/view.php?msg=invalid_email'));
        }

        foreach ($sanitizable + $verbatim as $value) {
            if (mb_strlen((string) $value) > 225) {
                $log_changes();
                $utils->redirect($utils->siteUrl('/admin/settings/view.php?msg=too_long'));
            }
        }

        if (!empty($sanitizable)) {
            $settings->updateSettings($sanitizable);
        }

        if (!empty($verbatim)) {
            $settings->updateSettings($verbatim);
        }

        $log_changes();

        $status = "settings_updated";
    }

    $utils->redirect($utils->siteUrl('/admin/settings/view.php?msg=' . $utils->sanitize($status)));
}
