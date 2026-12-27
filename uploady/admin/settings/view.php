<?php
include_once '../session.php';

use Uploady\Form;

$page_title = $lang['admin']['settings'];

// These values are not escaped in the database
$raw = fn($key) => htmlspecialchars($st[$key] ?? '', ENT_QUOTES, 'UTF-8');
$text = $lang['admin'];

$sections = [
    'general' => ['sliders', $text['settings_general']],
    'access' => ['shield-lock', $text['settings_access']],
    'email' => ['envelope', $text['settings_email']],
    'services' => ['plug', $text['settings_services']],
    'social' => ['share', $text['settings_social']],
];

$services = array_filter([
    'adsense' => ['adsense_status', 'Google AdSense', 'adsense_client_code', $text['adsense_code']],
    'analytics' => ['analytics_status', 'Google Analytics', 'analytics_code', $text['analytics_code']],
], fn($module) => $utils->module_exist($module), ARRAY_FILTER_USE_KEY);

$is_scanner_down = ($st['virus_scanner'] ?? 0) == 1 && !(new Uploady\VirusScanner())->isAvailable();

include_once '../components/layout-header.php';
?>

<div class="settings">
    <nav class="app-nav settings-nav" aria-label="<?= $text['settings'] ?>">
        <?php foreach ($sections as $id => [$icon, $title]) : ?>
            <a href="#<?= $id ?>"><i class="bi bi-<?= $icon ?>" aria-hidden="true"></i><?= $title ?></a>
        <?php endforeach; ?>
    </nav>

    <form method="post" action="<?= $utils->siteUrl('/admin/settings/actions/edit.php') ?>" enctype="multipart/form-data">
        <?= $utils->input('csrf', $_SESSION['csrf']); ?>

        <section class="panel" id="general">
            <div class="panel-bar"><h2 class="h6 mb-0"><?= $text['settings_general'] ?></h2></div>
            <div class="panel-body">
                <?= Form::input('website_name', $text['website_name'], $st['website_name'] ?? '', ['required' => true, 'maxlength' => 225]) ?>
                <?= Form::input('website_headline', $text['website_headline'], $st['website_headline'] ?? '', ['maxlength' => 225]) ?>
                <?= Form::input('description', $text['website_description'], $st['description'] ?? '', ['maxlength' => 225], $text['website_description_help']) ?>
                <?= Form::input('keywords', $text['keywords'], $st['keywords'] ?? '', ['maxlength' => 225], $text['keywords_help']) ?>

                <div class="field-row">
                    <?php foreach (['logo' => 'website_logo', 'favicon' => 'website_favicon'] as $image => $key) : ?>
                        <div class="field">
                            <label class="form-label" for="<?= $key ?>"><?= $text[$image] ?></label>
                            <?php if (!empty($st[$key])) : ?>
                                <div class="image-setting">
                                    <img src="<?= $utils->html($st[$key]) ?>" alt="">
                                    <button class="btn btn-default" type="submit" form="delete-<?= $image ?>"><?= $lang['general']['delete'] ?></button>
                                </div>
                            <?php endif; ?>
                            <input class="form-control" type="file" id="<?= $key ?>" name="<?= $key ?>" accept="image/*">
                        </div>
                    <?php endforeach; ?>
                </div>

                <?php $brand_color = $st['brand_color'] ?? '' ?: Uploady\BrandColor::DEFAULT; ?>
                <div class="field">
                    <label class="form-label" for="brand_color"><?= $text['brand_color'] ?></label>
                    <div class="input-row">
                        <input class="form-control form-control-color" type="color" id="brand_color" name="brand_color" value="<?= $utils->html($brand_color) ?>" aria-describedby="brand_color-help">
                        <button class="btn btn-default" type="button" data-set="#brand_color" data-value="<?= Uploady\BrandColor::DEFAULT ?>"><?= $text['default_color'] ?></button>
                    </div>
                    <div class="form-text" id="brand_color-help"><?= $text['brand_color_help'] ?></div>
                </div>

                <div class="field-row">
                    <?= Form::input('owner_name', $text['owner_name'], $st['owner_name'] ?? '', ['maxlength' => 225]) ?>
                    <?= Form::input('owner_email', $text['owner_email'], $st['owner_email'] ?? '', ['type' => 'email', 'required' => true, 'maxlength' => 225], $text['owner_email_help']) ?>
                </div>
            </div>
        </section>

        <section class="panel" id="access">
            <div class="panel-bar"><h2 class="h6 mb-0"><?= $text['settings_access'] ?></h2></div>
            <div class="panel-body">
                <?= Form::switch('public_upload', $text['public_upload'], $st['public_upload'] ?? 0, $text['public_upload_help']) ?>
                <?= Form::switch('disable_signup', $text['disable_signup'], $st['disable_signup'] ?? 0, $text['disable_signup_help']) ?>
                <?= Form::switch('virus_scanner', $text['virus_scanner'], $st['virus_scanner'] ?? 0, $text['virus_scanner_help']) ?>
                <?php if ($is_scanner_down) : ?>
                    <div class="alert alert-danger" role="alert"><?= $text['notice_scanner'] ?></div>
                <?php endif; ?>
                <?= Form::switch('maintenance_mode', $text['maintenance_mode'], $st['maintenance_mode'] ?? 0, $text['maintenance_mode_help']) ?>
                <?= Form::switch('comments_status', $text['comments_status'], $st['comments_status'] ?? 1, $text['comments_status_help']) ?>
                <?= Form::switch('requests_status', $text['requests_status'], $st['requests_status'] ?? 1, $text['requests_status_help']) ?>
                <?= Form::switch('sharing_status', $text['sharing_status'], $st['sharing_status'] ?? 1, $text['sharing_status_help']) ?>
                <?= Form::select('log_days', $text['log_days'], array_combine(Uploady\ActivityLog::DAYS, array_map(
                    fn($days) => $days ? str_replace('{days}', $days, $text['days']) : $text['forever'],
                    Uploady\ActivityLog::DAYS
                )), $st['log_days'] ?? 365, [], $text['log_days_help']) ?>
            </div>
        </section>

        <section class="panel" id="email">
            <div class="panel-bar"><h2 class="h6 mb-0"><?= $text['settings_email'] ?></h2></div>
            <div class="panel-body">
                <?= Form::switch('smtp_status', $text['smtp_status'], $st['smtp_status'] ?? 0, $text['smtp_status_help']) ?>
                <div class="field-row">
                    <?= Form::input('smtp_host', $text['smtp_host'], $raw('smtp_host'), ['placeholder' => 'smtp.example.com', 'maxlength' => 225]) ?>
                    <?= Form::input('smtp_port', $text['smtp_port'], $raw('smtp_port'), ['placeholder' => '587', 'inputmode' => 'numeric', 'maxlength' => 5]) ?>
                </div>
                <div class="field-row">
                    <?= Form::input('smtp_username', $text['smtp_username'], $raw('smtp_username'), ['autocomplete' => 'off', 'maxlength' => 225]) ?>
                    <?= Form::input('smtp_password', $text['smtp_password'], $raw('smtp_password'), ['type' => 'password', 'autocomplete' => 'new-password', 'maxlength' => 225]) ?>
                </div>
                <?= Form::select('smtp_security', $text['smtp_security'], ['none' => $text['smtp_security_none'], 'tls' => 'TLS', 'ssl' => 'SSL'], $st['smtp_security'] ?? 'none') ?>

                <div class="field">
                    <button class="btn btn-default" type="button" data-test-email="<?= $utils->siteUrl('/admin/settings/actions/test_email.php') ?>" data-error="<?= $text['msg_error'] ?>">
                        <i class="bi bi-send me-2" aria-hidden="true"></i><?= $text['send_test_email'] ?>
                    </button>
                    <div class="form-text"><?= $text['send_test_email_help'] ?></div>
                    <div class="alert mt-3 mb-0" role="status" data-test-email-result hidden></div>
                </div>
            </div>
        </section>

        <section class="panel" id="services">
            <div class="panel-bar"><h2 class="h6 mb-0"><?= $text['settings_services'] ?></h2></div>
            <div class="panel-body">
                <?= Form::switch('country_status', $text['country_status'], $st['country_status'] ?? 1, $text['country_status_help']) ?>
                <hr>
                <?= Form::select('captcha_service', $text['captcha_service'], ['off' => $text['off']] + Uploady\Captcha::SERVICES, Uploady\Captcha::getService($st), [], $text['captcha_help']) ?>
                <?php foreach (Uploady\Captcha::SERVICES as $service => $name) : ?>
                    <fieldset class="field-row" aria-label="<?= $name ?>" data-shown-for="captcha_service" data-option="<?= $service ?>">
                        <?= Form::input("{$service}_site_key", "{$name}: {$text['recaptcha_site_key']}", $raw("{$service}_site_key"), ['autocomplete' => 'off', 'maxlength' => 225]) ?>
                        <?= Form::input("{$service}_secret_key", "{$name}: {$text['recaptcha_secret_key']}", $raw("{$service}_secret_key"), ['autocomplete' => 'off', 'maxlength' => 225]) ?>
                    </fieldset>
                <?php endforeach; ?>

                <?php foreach ($services as [$status, $name, $code, $label]) : ?>
                    <hr>
                    <?= Form::switch($status, $name, $st[$status] ?? 0, $text['google_pages_help']) ?>
                    <?= Form::input($code, $label, $raw($code), ['autocomplete' => 'off', 'maxlength' => 225]) ?>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="panel" id="social">
            <div class="panel-bar"><h2 class="h6 mb-0"><?= $text['settings_social'] ?></h2></div>
            <div class="panel-body">
                <?php foreach (['twitter_link' => 'X (Twitter)', 'instagram_link' => 'Instagram', 'linkedin_link' => 'LinkedIn'] as $key => $label) : ?>
                    <?= Form::input($key, $label, $raw($key), ['type' => 'url', 'placeholder' => 'https://', 'maxlength' => 225]) ?>
                <?php endforeach; ?>
            </div>
        </section>

        <div class="save-bar">
            <button class="btn btn-primary" type="submit"><?= $text['save'] ?></button>
        </div>
    </form>
</div>

<?php foreach (['logo', 'favicon'] as $image) : ?>
    <form method="post" action="<?= $utils->siteUrl('/admin/settings/actions/edit.php') ?>" id="delete-<?= $image ?>">
        <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
        <input type="hidden" name="delete_<?= $image ?>" value="1">
    </form>
<?php endforeach; ?>

<?php include_once '../components/layout-footer.php'; ?>
