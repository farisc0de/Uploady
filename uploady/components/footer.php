        <?php if (empty($full_width)) : ?>
            </div>
        <?php endif; ?>
    </main>

    <footer class="site-footer">
        <div class="site-width">
            <span>&copy; <?= date('Y') ?> <?= $site_name ?></span>

            <nav aria-label="<?= $lang['general']['quick_links'] ?>">
                <?php foreach ($menu_pages as $menu_slug => $menu_title) : ?>
                    <a href="<?= $page_link($menu_slug) ?>"><?= $utils->html($menu_title) ?></a>
                <?php endforeach; ?>
                <a href="<?= $utils->siteUrl('/supported.php') ?>"><?= $lang['general']['supported_formats'] ?></a>
            </nav>

            <div class="site-social">
                <?php foreach (['twitter' => ['twitter-x', 'X'], 'instagram' => ['instagram', 'Instagram'], 'linkedin' => ['linkedin', 'LinkedIn'], 'github' => ['github', 'GitHub']] as $network => [$network_icon, $network_name]) : ?>
                    <?php if (!empty($st["{$network}_link"])) : ?>
                        <a class="btn btn-icon" href="<?= htmlspecialchars($st["{$network}_link"], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener">
                            <i class="bi bi-<?= $network_icon ?>" aria-hidden="true"></i>
                            <span class="visually-hidden"><?= $network_name ?></span>
                        </a>
                    <?php endif; ?>
                <?php endforeach; ?>
                <span><?= $lang['general']['powered_by'] ?> <a href="https://github.com/farisc0de/Uploady" target="_blank" rel="noopener">Uploady</a></span>
            </div>
        </div>
    </footer>

    <?php if ($needs_share_dialog) : ?>
        <?php include_once APP_PATH . 'components/share-dialog.php'; ?>
    <?php endif; ?>

    <?php
    $utils->script('vendor/bootstrap/bootstrap.bundle.min.js');
    $utils->script('js/site.js');
    array_map([$utils, 'script'], $page_scripts ?? []);

    // Custom scripts must not see passwords and codes, or stop somebody from logging in
    $is_private_page = Uploady\Form::hasPassword()
        || in_array($current_script, ['auth.php', 'profile/auth.php', 'forgot-password.php', 'resend-activation.php'], true);

    if (!$is_safe_mode && !$is_private_page) {
        $utils->script($utils->siteUrl(Uploady\CustomFiles::codeUrl('js')));
    }

    // Google gets the address and the title of a page. On other pages, these can have the
    // link and the name of a file, or the code to reset a password
    if (in_array($current_script, ['index.php', 'supported.php', 'page.php'], true)) {
        include_once APP_PATH . 'modules/adsense/main.php';
        include_once APP_PATH . 'modules/analytics/main.php';
    }
    ?>
</body>

</html>
