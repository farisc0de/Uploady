# Working on Uploady

Instructions for AI coding tools, and for every developer who starts with this project. The [README](README.md) explains Uploady to its users, this file explains the code.

Uploady is a file sharing website with PHP 8.2+ and MySQL, without a framework and without a build step. It uses the **Page Controller pattern with a service layer**, which is similar to MVC: every page and every action is its own file, and the classes in `src/Uploady/` have the rules and the queries. People install it by copying the folder `uploady/` to cheap web hosting. Keep it that simple.

| Folder | Content |
| --- | --- |
| `uploady/` | Everything that users install |
| `tests/` | PHPUnit tests. They are never deployed |
| `docs/` | Screenshots of the README |

## The most important rules

1. **Never trust an id from the request.** Check that the file, comment or upload request belongs to the user before you show or change it.
2. **Every change is a POST request to a script in an `actions/` folder.** `RequestGuard` checks the login, the role and the form token there. Never change data in a GET request.
3. **Escape everything that you print**, and use bound parameters in every query.
4. **Never change the installer for a new table, column or setting.** Use `DatabaseUpgrade.php`, so old websites get it too.
5. **The website must still work if the database upgrade failed.** Visitors get no error, only the new feature is missing.
6. **Add every text to all five languages:** en, es, it, ru and ar.
7. **Load nothing from other servers.** Only services that an admin turned on may do that, and they must not get links or names of private files.
8. **Write a test for every change.** For a bug, write the failing test first.
9. **Do not edit `uploady/vendor/` and `uploady/assets/vendor/` by hand.**

## Start a local website

You need PHP 8.2 or higher with `curl`, `fileinfo`, `gd`, `mbstring` and `pdo_mysql`, and MySQL 5.7+ or MariaDB 10.4+. The Composer packages of Uploady are in the repository, so there is nothing to install.

```bash
mysql -u root -e "CREATE DATABASE uploady_dev CHARACTER SET utf8mb4"
cd uploady
export UPLOADY_DB_HOST=127.0.0.1 UPLOADY_DB_NAME=uploady_dev UPLOADY_SITE_URL=http://127.0.0.1:8000
php -S 127.0.0.1:8000 -t . ../tests/src/Support/router.php
```

Open `http://127.0.0.1:8000/install.php` and create the admin account. In PowerShell, set the variables with `$env:UPLOADY_DB_HOST = "127.0.0.1"`.

- The router is needed, because PHP's own web server does not read `.htaccess`.
- **The installer changes `config/environment.php`, which is in Git.** Do not commit it, and do not commit new folders in `uploads/`. Undo the change with `git restore uploady/config/environment.php`.
- Without a mail server, activate a new account in the database: `UPDATE users SET is_active = 1`.
- To see errors in the browser, use `'development'` for `$environment` at the top of `config/environment.php`.

## Run the tests

```bash
cd tests
composer install
vendor/bin/phpunit --filter StorageTest   # one class, while you work
vendor/bin/phpunit                        # everything, takes several minutes
```

- They need MySQL on `127.0.0.1` with `root` and no password. Change it with `UPLOADY_TEST_DB_HOST`, `UPLOADY_TEST_DB_USER` and `UPLOADY_TEST_DB_PASS`.
- **They delete the database `uploady_test`.** Never run two test runs at the same time.
- They install a copy of Uploady in the temporary folder and use it like a visitor, over HTTP. So they do not depend on how the code is organized.
- A test also fails if PHP logs an error. If the test causes it on purpose, call `$this->app->ignoreErrors()`.
- Windows skips the tests with parallel requests. GitHub runs everything on Linux, see [What GitHub checks](#what-github-checks).

Helpers in `tests/src/Support/`:

```php
$bob = $this->loggedInUser('bob');          // creates the account and logs in
$guest = $this->guest();                    // a visitor without an account
$admin = $this->admin();
$id = $bob->upload('a.txt', 'some text')->json('file_id');
$bob->submit('profile/actions/tag.php', ['fileid' => [$id], 'tags' => 'work'], 'profile/my_files.php'); // with the form token
$this->setting('public_upload', '1');
$this->app->value('SELECT downloads FROM files WHERE file_id = ?', [$id]);
```

`get`, `post`, `submit` and `upload` return a response with `status`, `location`, `body` and `json()`. Accounts and files are reset before every test. Restore other rows in `tearDown()`, for example the limits of a role.

### Check the code

```bash
cd tests
composer fix     # corrects the code style (PSR-12)
composer check   # code style and PHPStan, also runs on GitHub
```

- PHPStan finds mistakes without running the code. Correct the mistake, and do not hide it with a comment, a cast or an entry in the baseline.
- `tests/phpstan-baseline.neon` has the messages that are already known. If you correct one of them, remove it with `composer stan -- --generate-baseline phpstan-baseline.neon`. The file must only get shorter.

## How a request works

```
page or action
└── session.php (admin/session.php in the admin panel)
    ├── config/config.php   constants and environment variables
    │   └── init.php        creates the objects, upgrades the database, maintenance mode
    ├── login, 2FA and the pages that guests may open
    ├── src/preferences.php language, direction, theme and texts
    ├── RequestGuard        login, role, POST and form token of actions
    └── Cleanup             deletes expired files after the answer, about once an hour
```

After `session.php`, these variables exist:

| Variable | Content |
| --- | --- |
| `$db`, `$utils`, `$user`, `$auth`, `$role`, `$settings` | Objects of the classes in `src/Uploady/` |
| `$st` | All settings as an array |
| `$data` | The account that is logged in, or `null` |
| `$lang` | The texts: `$lang['general'][...]`, `$lang['admin'][...]` |
| `$language`, `$direction`, `$theme` | For example `ar`, `rtl`, `dark` |
| `$current_script` | The path of the running script, for example `profile/auth.php`. Use this for access checks and never the URL |

A page has three parts: `logic/...Logic.php` prepares the data, the page prints the HTML, and an action in `actions/` receives the form and redirects back with `?msg=...`. Good examples are `profile/requests.php` with `profile/logic/requestsLogic.php` and `profile/actions/request.php`, and `admin/reports/`.

### The data

- **An account has two ids.** `users.id` is a number for the account. `users.user_id` is a long hash: the folder in `uploads/` and the owner in `files.user_id`. Guests also have one, in `$_SESSION['user_id']`.
- **Roles:** 1 is User, 2 is Guest and 3 is Admin.
- `files.file_data`, `file_settings` and `user_data` are JSON. The database fills columns like `filename`, `country` and `has_password` from them, so lists are fast. Do not write to these columns.
- Get the name of a file on the disk with `$utils->getStoredFilename()`. `filename` is what the user sees.

### Important classes

| Class | Use it for |
| --- | --- |
| `RequestGuard` | Access to actions, see below |
| `DatabaseUpgrade` | Tables, columns, indexes and settings |
| `FileAccess` | Blocks, passwords, expiry and download limits. Everything that shows or sends a file must use it |
| `Uploader` | Check and save a file. `PartialUploads` and `PartUpload` are for files in several parts |
| `Storage` | Storage limits. It has locks, so parallel uploads can't exceed them |
| `FileTypes` | Supported types and size limits |
| `UploadHandler` | Queries for files, with filters and pages |
| `RateLimiter` | Limits like "10 times in an hour" |
| `ClientAddress`, `DataCollection` | The IP address of the visitor. Never read `X-Forwarded-For` yourself |
| `ActivityLog` | What admins and users did |
| `Form` | Fields with a label, help and the right attributes |
| `CustomFiles`, `CustomCode` | Custom CSS, JavaScript and translations of the admin |

Uploaded files are only sent by `file.php`. It also gets the direct links to `uploads/`, through `.htaccess` or the Nginx rules in the README.

## How to add things

### An action

1. Create the file in `actions/`, `profile/actions/` or `admin/<area>/actions/`. Include `session.php` first: `'../session.php'` in `actions/`, `'../../session.php'` in the other folders.
2. It is protected now. Without any other change, it needs an account, a POST request and a form token, and in `admin/` also the role of an admin.
3. Add it to a list in `RequestGuard` only if you need something else: `GUEST_ACTIONS` for visitors without an account, `JSON_ACTIONS` for scripts, `RESULT_PAGES` for the page with the result. A page that receives its own form belongs in `FORM_PAGES` and checks the token itself.
4. The form needs `<?= $utils->input('csrf', $_SESSION['csrf']) ?>`.
5. Check that the data belongs to the user, record important changes with `ActivityLog`, and redirect.

`RequestGuardTest` finds new actions by itself. If guests may use the action, add it to `GUEST_ACTIONS` in the test too.

### A page

Start with a similar page. Public pages include `components/header.php` and `footer.php`, which explain their variables at the top. Admin pages include `admin/components/layout-header.php` and `layout-footer.php`, and lists also `components/table-tools.php`.

If guests may open a page while public uploads are off, add it to `$allowed_pages` in `init.php`.

### A table, a column or a setting

Everything is in `src/Uploady/DatabaseUpgrade.php`:

1. Add it to `TABLES`, `COLUMNS` or `INDEXES`. For a setting, call `saveSetting()` in `updateRows()` with `if ($version < NEW_VERSION)`.
2. Increase `VERSION` by one. Do this once for each release, not for each change. On your own website, set `db_version` in the table `settings` one lower to run the upgrade again.
3. Search for the old version number in `tests/src/` and replace it. Add new tables, columns and indexes to `downgrade()` in `UpgradeTest`.
4. Catch `\PDOException` where the new table or column is used, or use a default like `($st['new_status'] ?? 0)`.

`Settings::updateSettings()` only changes rows that exist, so a new setting must be in the upgrade. If its name ends with `_status`, it is a switch, and the activity log shows its value. For other settings, the log only shows that they changed, because they can be secret.

### A text

Add it to all five files in `languages/`, as `general` for public pages or `admin` for the admin panel. Replace parts with `str_replace('{name}', ...)`. Never print a text into a `<script>`, use `json_encode` or a `data-` attribute. `LanguagesTest` finds missing translations.

- `msg_<name>` in `admin` is shown after a redirect to `?msg=<name>`. Names that end with words like `_created` or `_deleted` are green, the others are red. The list is in `layout-header.php`.
- `log_<action>` is the text of an entry in the activity log. New actions also belong in `ActivityLog::ACTIONS`.

If you are not a native speaker, say so in the pull request.

### A package

```bash
cd uploady
composer require vendor/package --prefer-dist
```

Commit `composer.json`, `composer.lock` and `vendor/`. The package must support PHP 8.2. Read the changelog before an update: `UploadPackageTest` has examples of what an update of PhpFileUploading can break. Libraries for the browser go to `assets/vendor/` with their license.

## Security

- **Output:** use `$utils->html()` for settings, filenames and usernames, because old values can already be escaped in the database. Use `htmlspecialchars($text, ENT_QUOTES, 'UTF-8')` for texts that are stored as they were entered, for example tags, comments and titles.
- **Input:** a field can be an array or missing. Check it with `is_string($_POST['name'] ?? null)`.
- **Files:** use `basename()` for names, and check the content of a file and not only its extension. The database row is only created after the file was checked and saved.
- **Secrets:** never log or print passwords, API keys, security codes or unknown usernames. People sometimes enter their password in the wrong field.
- **Same answer:** do not tell visitors if an account, a file or a link exists. For example, closed and unknown upload requests look the same.
- **Passwords:** important changes of an account need the current password. `Auth` limits wrong ones.
- **Scripts on private pages:** custom JavaScript, AdSense and Analytics do not run on pages with a password. See `CustomFiles::isPrivatePage()` and `components/footer.php`.
- **Server rules:** if you change `.htaccess`, change the Nginx rules in the README too, and mention it in the release notes.

If you find a security problem, do not describe it in a public issue, commit or pull request before it is fixed. See [SECURITY.md](SECURITY.md).

## Design

- Bootstrap 5.3 with our own files: `app.css` for everything, `website.css` for public pages.
- Use the variables, for example `var(--brand)`, `var(--app-surface)` and `var(--bs-border-color)`. Admins can change the brand color, so never write a color directly.
- Use logical properties like `margin-inline-start` and not `margin-left`, because Arabic is written from right to left. Put `dir="ltr"` around dates, sizes and links, and `<bdi>` around names.
- Pages must work with the keyboard. Buttons with only an icon need a text with the class `visually-hidden`.
- Add files with `$utils->style()` and `$utils->script()`, or `$page_styles` and `$page_scripts`. Their addresses change with the file, so browsers do not use an old one after an update.
- JavaScript has no build step and no framework. Add behavior with `data-` attributes. `site.js` already has `data-copy`, `data-share`, `data-confirm` and `data-auto-submit`.
- **Check every change in a browser:** light and dark mode, Arabic, and widths of 1200, 768 and 320 pixels. Use `?lang=ar&theme=dark` on public pages and `?ui_lang=ar&theme=dark` in the admin panel.

## Code style

- PHP follows PSR-12, `composer fix` corrects it. JavaScript, CSS and JSON have two spaces.
- Classes have doc comments like the existing ones. New methods have types for all parameters and for the result. If a method always stops the script, its type is `never`.
- Write simple English in comments, texts and commits. A comment explains why, not what.
- Use names like `$is_saved` and `$has_filters` for booleans.
- Keep changes small, and do not reformat other code. Many old files are not perfect, improve only the parts that you touch.
- SonarCloud checks pull requests. It wants at most 3 `return` in a method, short methods, no nested `? :`, no repeated literals, and `camelCase` for new properties.
- Git stores LF. On Windows, the files can have CRLF, so scripts that replace text must handle both.

## Pull requests and releases

1. Create a branch from `main`. One pull request for each version keeps the overview.
2. The commit message says what changes for the user, and why.
3. Update the README if users have to know something.
4. Add the release notes to `CHANGELOG.md` under a heading like `## v4.4.0 (15 January 2027)`. They have the parts New, Security, Fixed, Changed and Before you update. The last one is the most important: database changes, new defaults, and what people have to do.
5. Wait until **All tests passed** and SonarCloud are green, and merge the pull request.
6. Create the tag. Everything else happens by itself:

```bash
git switch main && git pull
git tag v4.4.0
git push origin v4.4.0
```

The workflow `release.yml` checks the tag and the release notes, runs all tests again, starts the Docker image and uses it. Only then it publishes the image and creates the release with a ZIP file of `uploady/`. If something fails before that, nothing is published.

- **Do not create the release on the website of GitHub.** It would be public before the tests ran.
- If a tag failed, correct the problem and use the next number. Only delete and create a tag again if nothing was published. If GitHub itself had a problem, use **Re-run failed jobs**.
- A tag like `v4.4.0-beta.1` creates a pre-release, and the image does not become `latest`. It needs its own heading in `CHANGELOG.md`.

- The first number changes for a new design or if people have to do a lot, the second one for features, the last one for fixes.
- Security fixes come first and get their own small release.

### What GitHub checks

| Job | What it does |
| --- | --- |
| PHP and database | All tests with PHP 8.2, 8.3 and 8.4 and MySQL 9.4, and with the oldest supported databases, MySQL 5.7 and MariaDB 10.4 |
| Code quality | Code style, PHPStan, and the scripts of the pipeline |
| Update | Installs the last version and v4.0.0, updates them, and checks that files and settings are kept |
| Docker image | Builds the image, installs Uploady in it and uploads a file |
| All tests passed | Is green if all other jobs are. The rules of the branch `main` only need this one |

The workflow **Security** looks for known vulnerabilities in the packages, also every Monday. It does not stop a pull request or a release, but check every report: is Uploady affected, and is there an update?

The scripts are in `.github/scripts/`, and you can run them on your computer too. If the oldest supported version of PHP or of a database changes, change the README and `tests.yml` together.

## Before you say that it is done

- [ ] The new test fails without the change and passes with it
- [ ] `composer check` and the related tests pass. Say honestly which ones you did not run
- [ ] You used the feature in a browser, not only in tests
- [ ] It works for a guest, a user and an admin, and nobody can use the data of others
- [ ] All five languages have the texts
- [ ] The database upgrade works, and the website also works without it
- [ ] No test data, backups, secrets or changes of `config/environment.php` are in the commit

### Ask a person first

- Before you delete data or branches, publish something, or create a release
- Before you add a dependency or a service that gets data of visitors
- Before you change a default that existing websites would notice

### What does not fit

A rewrite with Laravel or Symfony, chat, online editing of documents, and end-to-end encryption. They would make Uploady hard to install, or break the preview and the virus scanner.
