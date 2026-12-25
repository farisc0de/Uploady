            </main>

            <footer class="app-footer d-flex flex-wrap justify-content-between gap-2">
                <span>&copy; <?= date('Y') ?> <?= $utils->html($st['website_name']) ?></span>
                <a class="link-secondary" href="https://github.com/farisc0de/Uploady" target="_blank" rel="noopener">Uploady</a>
            </footer>
        </div>
    </div>

    <?php
    $utils->script('vendor/bootstrap/bootstrap.bundle.min.js');
    $utils->script('js/site.js');
    $utils->script('js/admin.js');
    array_map([$utils, 'script'], $page_scripts ?? []);
    ?>
</body>

</html>
