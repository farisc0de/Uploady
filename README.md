<div align="center">
<a href="https://github.com/farisc0de/Uploady"><img src="https://raw.githubusercontent.com/farisc0de/Uploady/refs/heads/main/uploady_logo.png" alt="Uploady Logo" border="0" /></a>
</div>

[![License](https://img.shields.io/github/license/farisc0de/Uploady)](LICENSE) [![Release](https://img.shields.io/github/v/release/farisc0de/Uploady)](https://github.com/farisc0de/Uploady/releases/latest) [![Tests](https://github.com/farisc0de/Uploady/actions/workflows/tests.yml/badge.svg?branch=main)](https://github.com/farisc0de/Uploady/actions/workflows/tests.yml) [![Quality Gate Status](https://sonarcloud.io/api/project_badges/measure?project=farisc0de_Uploady&metric=alert_status)](https://sonarcloud.io/summary/new_code?id=farisc0de_Uploady)

# Uploady

Uploady is a file sharing website that you run on your own server. Upload a file, get a short link, and send it to anyone. You can also send a link to other people, so they can upload files to you.

It is built with PHP and MySQL, runs on ordinary web hosting or with Docker, and is free and open source under the MIT license.

| Home page | Download page |
| --- | --- |
| ![Home page with the upload box](docs/screenshots/home.png) | ![Download page with a preview](docs/screenshots/download.png) |
| **My Files** | **Upload requests** |
| ![List of the files of a user](docs/screenshots/my-files.png) | ![List of the links to receive files](docs/screenshots/upload-requests.png) |
| **What the sender of files sees** | **Admin panel** |
| ![Page where people without an account can upload files](docs/screenshots/request.png) | ![Dashboard of the admin panel](docs/screenshots/admin.png) |

## Contents

- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation): [web server](#standard-installation), [Nginx](#nginx), [Docker](#docker-deployment), [first steps](#first-steps)
- [Configuration](#configuration): [proxies](#proxies)
- [Updating](#updating)
- [Guides](#guides): [upload requests](#upload-requests), [large files](#large-files), [deleting expired files](#deleting-expired-files), [two-factor authentication](#two-factor-authentication), [protection against bots](#protection-against-bots), [custom code](#custom-css-and-javascript), [languages](#languages), [virus scanner](#clamav-integration-optional), [leftover files](#finding-leftover-files)
- [API](#api-usage)
- [Privacy](#privacy)
- [Development](#development)
- [Roadmap](#roadmap)

## Features

### Uploading

- **Several files at once** with drag and drop, progress, cancel and try again
- **Uploads continue** after a lost connection, even if the page was closed
- **Large files** are sent in parts, so they can be larger than the upload limits of PHP
- **Upload requests** let people without an account send files to you
- **78 file formats** are supported. The name, the type and the content of every file are checked
- **ClamAV** can scan every file for viruses (optional)

### Sharing

- **Short links** like `https://yourdomain.com/?f=Kx7mQ2pR9b` and QR codes
- **Preview** of images, videos, music and PDF files on the download page
- **Share** with the menu of the device, WhatsApp, Telegram, social media or email
- **File passwords**, also for direct links and the API
- **Expiry** after a number of days or downloads
- **Comments** from users with an account. The owner can turn them off for each file
- **Private tags**, search and filters to organize files
- **Image editor** for the uploaded images of a user

### Accounts

- **Two-factor authentication** with trusted devices and backup codes
- **Protection against stolen sessions:** important changes need the current password, and a new password logs out all other devices
- **Login lockout** after 5 wrong passwords, and optional protection against bots with Cloudflare Turnstile or Google reCAPTCHA
- **Public uploads and sign-up** can be turned on or off

### Administration

- **Dashboard** with interactive charts of uploads, storage and countries for the last 7 days to 12 months
- **Roles** with limits for the file size, the storage and the days until deletion
- **Reports** of visitors about files, with spam protection. Admins can block or delete the file, or dismiss the report
- **Blocked files** can't be opened or uploaded again
- **Activity log** of logins, changed settings and deleted files
- **Pages** like terms and privacy, with an editor and translations
- **Maintenance mode**

### Design

- **Multi-language support**, with right-to-left support. You can add more languages and change every text
- **Light and dark mode**, on computers and phones
- **Your own brand color, logo, favicon, CSS and JavaScript**, with a preview and earlier versions

## Requirements

- PHP 8.2 or higher. PHP 8.3 or higher is recommended, because PHP 8.2 gets no security updates after December 31, 2026
- MySQL 5.7 or higher, or MariaDB 10.4 or higher. The database user needs the permissions `SELECT`, `INSERT`, `UPDATE`, `DELETE`, `CREATE`, `ALTER` and `INDEX`
- Apache with `mod_rewrite` and `mod_headers`, and `AllowOverride All`, or [Nginx with extra rules](#nginx)
- The PHP extensions `pdo`, `pdo_mysql`, `gd`, `fileinfo`, `iconv`, `json` and `mbstring`
- Optional: the PHP extension `openssl` for encrypted email, Cloudflare Turnstile and Google reCAPTCHA
- Optional: ClamAV for virus scanning

## Installation

### Standard Installation

1. Download the [latest release](https://github.com/farisc0de/Uploady/releases/latest) and upload the content of its `uploady/` directory to your server. The Composer packages are included. If the release has a file like `uploady-v4.4.0.zip`, use that one, because it has only the files you need
2. Create an empty database
3. Enter your database and the address of your website in `config/config.php`. Replace the second value of these lines, or set the [environment variables](#configuration) instead:

```php
define("DB_HOST", "localhost");
define("DB_USER", "your_username");
define("DB_PASS", "your_password");
define("DB_NAME", "uploady");
define("SITE_URL", "https://yourdomain.com/");
```

4. Allow the web server to write to these files and directories:

```bash
chmod 775 uploads/ uploads/settings/
chmod 664 config/config.php config/environment.php
```

5. Open `https://yourdomain.com/install.php` and create your admin account
6. Delete `install.php`
7. Continue with the [first steps](#first-steps)

### Nginx

Nginx does not read the `.htaccess` files of Uploady. Without these rules, direct links ignore the password, the expiry date and the download limit of a file and also open blocked files, and an uploaded SVG file can run scripts on your website:

```nginx
# Your logo and custom code
location ^~ /uploads/settings/ {
    add_header X-Content-Type-Options "nosniff" always;
    add_header Content-Security-Policy "default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'; sandbox" always;
}

# Uploady checks and sends the uploaded files
location ^~ /uploads/ {
    rewrite ^ /file.php last;
}

# These files are only parts of other pages
location ~ ^/((admin/([^/]+/)?|profile/)?(components|logic)|src|modules|template|bin)/ {
    deny all;
}

# Logs can contain email addresses and server details
location ~* \.log$ {
    deny all;
}

location /api/ {
    try_files $uri /api/index.php?$query_string;
}
```

Put them before the `location` of your PHP files. If you changed the upload folder, use its name instead of `uploads`, here and in the `.htaccess` file for Apache.

### Docker Deployment

1. Clone the repository:

```bash
git clone https://github.com/farisc0de/Uploady
cd Uploady/uploady/
```

2. Create a file called `.env` with your settings:

```bash
UPLOADY_SITE_URL=http://localhost:8080
UPLOADY_MYSQL_HOST=uploady-db
UPLOADY_MYSQL_USER=uploady
UPLOADY_MYSQL_PASS=choose_a_password
UPLOADY_MYSQL_ROOT_PASS=choose_another_password
```

3. Build and run:

```bash
docker compose up -d
```

4. Open `http://localhost:8080/install.php` and create your admin account

These settings of the `.env` file are optional:

| Variable | Default | Description |
| --- | --- | --- |
| `UPLOADY_PORT` | `8080` | Port on the host |
| `UPLOADY_UPLOADS_PATH` | a Docker volume | Directory of the host for the uploaded files |
| `UPLOADY_MYSQL_DB` | `uploady` | Name of the database |
| `UPLOADY_UID`, `UPLOADY_GID` | `33` | User and group that own the uploaded files |
| `UPLOADY_HASH_FILENAMES`, `UPLOADY_CLAMAV_SOCKET`, `UPLOADY_TRUSTED_PROXIES` | | See [Configuration](#configuration) |

The image is also published as [`ghcr.io/farisc0de/uploady`](https://github.com/farisc0de/Uploady/pkgs/container/uploady). It is configured with the variables in [Configuration](#configuration).

If there is a proxy in front of the container, see [Proxies](#proxies).

### First Steps

Log in, open the admin panel, and go to **Settings**:

1. **Email:** enter your SMTP server and use **Send test email**. New users activate their account by email. If an email gets lost, they can request a new one on the login page
2. **Access and security:** choose if visitors can upload without an account and if they can sign up. Upload requests, comments and the share buttons are on by default
3. **General:** set the name, the logo and the brand color

Then open **Roles** and check the limits. A new installation allows files of 50 MB for guests, 150 MB for users and 500 MB for admins, without a limit for the storage. All guests share the storage of their role.

Before you publish the website, write your terms and your privacy policy under **Page translations**. [Privacy](#privacy) lists the data that Uploady stores.

## Configuration

Uploady reads these environment variables. If you don't use them, change the values in `config/config.php`.

| Variable | Default | Description |
| --- | --- | --- |
| `UPLOADY_DB_HOST` | `localhost` | Database server |
| `UPLOADY_DB_USER` | `root` | Database user |
| `UPLOADY_DB_PASS` | | Database password |
| `UPLOADY_DB_NAME` | `uploady` | Database name |
| `UPLOADY_SITE_URL` | `http://localhost/` | Address of your website |
| `UPLOADY_UPLOAD_FOLDER` | `uploads` | Directory of the uploaded files |
| `UPLOADY_HASH_FILENAMES` | `true` | Set it to `false` to keep the original filenames in the direct links |
| `UPLOADY_MAX_SIZE` | `1 GB` | Largest file if the role of a user does not exist any more. The normal limits are in the roles |
| `UPLOADY_CLAMAV_SOCKET` | `/var/run/clamav/clamd.sock` | [Socket or address of ClamAV](#configure-uploady-for-clamav). It is not in `config/config.php` |
| `UPLOADY_TRUSTED_PROXIES` | private addresses and Cloudflare | [Proxies](#proxies) that can send the address of a visitor. It is not in `config/config.php` |

Everything else is in the admin panel.

### Proxies

If there is a proxy, load balancer or CDN in front of your website, Uploady needs the address of the visitor from it. Otherwise all visitors seem to have the same address and share the limits for wrong passwords and reports.

- **Cloudflare**, and proxies with a private address like `10.0.0.2` or in a Docker network, work without any configuration
- **For other proxies**, set `UPLOADY_TRUSTED_PROXIES` to their addresses or networks, for example `203.0.113.10,198.51.100.0/24`. This replaces the normal list
- **If there is no proxy** and visitors connect from a private network, use `none`. Then nobody can send a wrong address

The proxy must add the address to the header `X-Forwarded-For`, or send it as `X-Real-IP`. If it handles HTTPS, it must also send `X-Forwarded-Proto: https`, so the session cookie is only sent over HTTPS. This is an example for Nginx:

```nginx
location / {
    proxy_pass http://127.0.0.1:8080;
    proxy_set_header Host $host;
    proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
    proxy_set_header X-Forwarded-Proto $scheme;
    client_max_body_size 10m;
}
```

To check it, log in and open **Activity** in the admin panel. It shows the address of the visitor, and the address of the proxy in brackets.

If you can't set environment variables, add this line to `config/config.php`:

```php
define("TRUSTED_PROXIES", "203.0.113.10");
```

## Updating

1. Read the [release notes](https://github.com/farisc0de/Uploady/releases) of all versions after yours
2. **Back up your files and your database.** Uploady updates the database, and an older version may not work with it any more
3. **If you update from v3.1.9 or earlier**, copy your own code and the languages that you changed, because they moved:
   - `assets/css/custom.css` and `assets/js/custom.js` to `uploads/settings/`
   - The changed files of `languages/` to `uploads/settings/languages/`
4. Delete the old files and upload the new ones, so no outdated files stay on the server. **Keep** these:
   - `config/config.php`, and `config/environment.php` if you changed it
   - `uploads/`. It also has your logo, your custom code and your changes to the translations, in `uploads/settings/`
5. If you changed the `.htaccess` file, add your changes to the new one. **If you use Nginx and update from v3**, add the new [rules](#nginx)
6. Open the admin panel. This updates the database, which can take a few minutes on large websites
7. Delete `install.php` again

If the database user is not allowed to change tables, the admin panel shows the missing permission and the SQL code that you can run yourself. Visitors can use the website in the meantime.

### With Docker

Run this in the `uploady/` directory:

```bash
git pull
docker compose up -d --build
```

The database, the uploaded files, your custom code and your changes to the translations are kept.

**If you update from v3.1.9 or earlier**, custom code and translations are still inside the container. Before you update, copy them to the upload folder. Replace `en.json` with the languages that you changed:

```bash
docker exec -w /var/www/html uploady sh -c 'mkdir -p uploads/settings/languages && cp assets/js/custom.js assets/css/custom.css uploads/settings/ && cp languages/en.json uploads/settings/languages/'
```

## Guides

### Upload Requests

With an upload request, people without an account can send files into yours, even if public uploads are off.

1. Open **My Files → Upload requests → New request**
2. Enter a title, and if you want a message, a last day, a number of files and a password
3. Copy the link and send it

The files appear in **My Files** with the name that the sender entered. They count for your storage and follow the limits of your role. Senders never see your other files, your email address or your free space. You can close, reopen or delete a request at any time, and the files stay.

Admins can turn this off under **Settings → Access and security**.

### Large Files

The upload page sends files of more than 1 MB in parts of 5 MB or less. If the server only accepts smaller requests, the browser uses smaller parts. So you only have to set the limits in the roles.

If the connection is lost, the browser tries again. If the page was closed, the user can select the same file again within a day to continue.

Upload requests work in the same way. The API and browsers without JavaScript send a file in one request, so `upload_max_filesize` and `post_max_size` in your `php.ini` must allow its whole size.

### Deleting Expired Files

Files that reached their last day or their download limit can't be opened any more. Uploady deletes them about once an hour while people visit the website, so you do not have to set anything up.

If they must be deleted on time without visitors, run this script in a scheduled task. Use the user of the web server, for example with `sudo crontab -u www-data -e`:

```
*/15 * * * * php /path/to/uploady/bin/delete-expired-files.php > /dev/null
```

With Docker, add this to the crontab of the host:

```
*/15 * * * * docker exec uploady php /var/www/html/bin/delete-expired-files.php > /dev/null
```

Users choose the days and the downloads in the settings of a file. Admins can also set the **Days until deletion** of a role, for example 7 days for guests. Users can choose a shorter time then, but not a longer one. Files that were uploaded before are not changed.

### Two-Factor Authentication

Users turn it on under **Account Settings → Two-Factor Authentication** with an app like Google Authenticator. They get 10 backup codes to log in without the phone. Every code works once, and new ones can be created on the same page.

If somebody loses the phone and has no backup codes, an admin with access to the database can turn it off:

```sql
UPDATE users SET otp_status = 0, otp_secret = NULL WHERE username = 'the_username';
```

### Protection Against Bots

Under **Settings → External services**, you can protect the login, signup, activation and report forms with one of these services:

| | Cloudflare Turnstile | Google reCAPTCHA |
| --- | --- | --- |
| Keys | [Create a widget](https://dash.cloudflare.com/?to=/:account/turnstile) and add your domain | [Register your website](https://www.google.com/recaptcha/admin/create) with **reCAPTCHA v3** |
| Visitors see | A small box. Some have to click on it | Only a text |
| Your website must use Cloudflare | No | No |

For a new website, we recommend Turnstile. If reCAPTCHA already works for you, there is no need to change it. Only one service is used at a time.

Uploady checks the secret key of Turnstile when you save it. It can't check the site key, the domain and the keys of reCAPTCHA, so test the login in a private window before you log out. If nobody can log in any more, turn the protection off in the database:

```sql
UPDATE settings SET setting_value = 'off' WHERE setting_key = 'captcha_service';
```

### Custom CSS and JavaScript

Add your own code in the admin panel under **Custom code**. It is saved in `uploads/settings/`, so updates keep it. Do not change the files in `assets/`, because an update replaces them.

- **Preview** shows your changes on the website, but only to you. Visitors see them after you click **Publish**
- **Versions** has the last 10 versions of each code. You can look at them and restore one
- **Code for the page head** is for things like verification tags, fonts or a cookie banner

- For the main color, use the brand color in the settings. For other changes of the design, use the variables in `assets/css/app.css`. They are less likely to change in an update than the structure of a page
- JavaScript and the code for the page head are not used on pages where people enter a password or a security code, for example the login and the account page. CSS is used on every public page
- Both also run on download pages. If you add a service like a chat or visitor statistics, it can see the links and names of private files
- The admin panel never uses your code
- If your code breaks the website, open `/login.php?safe=1`. It turns your code off, but only for you

### Languages

Open **Languages** in the admin panel to turn languages on or off, and to change their texts. New languages start with the English texts. Your changes are saved in `uploads/settings/languages/`, so updates keep them.

### ClamAV Integration (Optional)

Uploady can scan every uploaded file with ClamAV.

#### Installing ClamAV

**Ubuntu/Debian:**

```bash
sudo apt update
sudo apt install clamav clamav-daemon
sudo systemctl start clamav-daemon
sudo systemctl enable clamav-daemon
```

**CentOS/RHEL:**

```bash
sudo yum install epel-release
sudo yum install clamav clamav-update clamd
sudo systemctl start clamd@scan
sudo systemctl enable clamd@scan
```

**macOS (Homebrew):**

```bash
brew install clamav
cp /usr/local/etc/clamav/freshclam.conf.sample /usr/local/etc/clamav/freshclam.conf
cp /usr/local/etc/clamav/clamd.conf.sample /usr/local/etc/clamav/clamd.conf
freshclam
clamd
```

Update the virus definitions with `sudo freshclam`.

#### Configure Uploady for ClamAV

Turn on **Virus scanner** under **Settings → Access and security**. The page shows a warning if Uploady can't connect to ClamAV.

When the option is on, files that can't be scanned are **not accepted**. If ClamAV stops, uploads are blocked until it runs again or you turn the option off.

Uploady connects to `/var/run/clamav/clamd.sock`. To use another socket or a ClamAV server, set the `UPLOADY_CLAMAV_SOCKET` environment variable:

```bash
UPLOADY_CLAMAV_SOCKET=/run/clamd.scan/clamd.sock  # CentOS/RHEL
UPLOADY_CLAMAV_SOCKET=tcp://clamav:3310           # another server or container
```

If you allow large files, set `StreamMaxLength` in `clamd.conf` to at least your largest upload size limit. Larger files are only accepted if the `clamscan` command is installed.

#### Verify ClamAV is Running

```bash
# Check socket exists
ls -la /var/run/clamav/clamd.sock

# Test ClamAV. It must report a virus
echo 'X5O!P%@AP[4\PZX54(P^)7CC)7}$EICAR-STANDARD-ANTIVIRUS-TEST-FILE!$H+H*' | clamdscan -
```

### Finding Leftover Files

Versions before v3.1.5 removed a deleted file from the database but could leave it on disk. To list those files, run this in the `uploady/` directory:

```bash
php bin/list-orphaned-files.php > orphaned-files.txt
```

With Docker:

```bash
docker exec uploady php /var/www/html/bin/list-orphaned-files.php > orphaned-files.txt
```

The script only lists files. Review the list and make a backup before you delete anything.

## API Usage

You find your API key on your account page after you enter your password. If somebody else learns it, replace it there. The API is at the root of the domain, for example `https://yourdomain.com/api/`.

### Upload a File

```bash
curl --location 'https://yourdomain.com/api/upload' \
--header 'X-API-KEY: your_api_key_here' \
--form 'file=@"/path/to/your/file.jpg"'
```

The whole file is sent in one request. The limits of your role are used, also the days until deletion. The response has the status `201`:

```json
{
  "filename": "file.jpg",
  "filehash": "64764c0476b51429...",
  "filesize": "1.50 MB",
  "uploaddate": "2026-12-24 12:00:00",
  "filemime": "image/jpeg",
  "user_id": "336382cceaa16c15...",
  "file_id": "7493113c2ea58a45...",
  "qrcode": "https://quickchart.io/qr?text=...",
  "downloadlink": "https://yourdomain.com/download.php?file_id=...",
  "directlink": "https://yourdomain.com/uploads/336382cceaa16c15.../b125c3a1031f6af6....jpg",
  "deletelink": "https://yourdomain.com/delete.php?file_id=...&user_id=...",
  "editlink": "https://yourdomain.com/edit.php?file_id=...&user_id=...",
  "shortlink": "https://yourdomain.com/?f=Kx7mQ2pR9b"
}
```

- `filehash` is the SHA-256 hash of the file
- `qrcode` is the address of an image at quickchart.io. If you open it, this service learns the link of the file

### Get a File

```bash
curl 'https://yourdomain.com/api/list/7493113c2ea58a45...'
```

This does not need an API key. The response has the status `200` and the same fields, without `user_id`, `deletelink` and `editlink`.

### Errors

| Status | Reason |
| --- | --- |
| `400` | The API key or the file is missing, the file is not allowed, too large or infected, or the storage is full |
| `401` | The API key is not valid or the account is not active |
| `403` | The file has a password |
| `404` | The file does not exist, or an admin blocked it |
| `405` | The method is not allowed |
| `503` | The file could not be scanned for viruses |

## Privacy

The pages of Uploady load no scripts, fonts or images from other servers, unless you turn on Cloudflare Turnstile, Google reCAPTCHA, AdSense or Google Analytics. Turnstile and reCAPTCHA are only loaded on the pages with a protected form, and their provider gets the IP address of the visitor.

AdSense and Google Analytics are only used on the home page, the list of supported formats and your own pages, for example your terms. They are not on download pages, because Google would get the links and names of private files there.

**Uploady stores this data.** Mention it in your privacy policy:

| Data | Kept until |
| --- | --- |
| IP address, country, browser and operating system of every upload | The file is deleted |
| Name that the sender of an upload request enters | The file is deleted |
| Comments with the username of the author | The comment, the file or the account is deleted |
| Email address and text of people who report a file | An admin deletes the report |
| Activity log with usernames and IP addresses | 365 days. You can change this in the settings |

**The country is looked up at another service.** The server sends the IP address of the uploader to [country.is](https://country.is), or to [ipapi.co](https://ipapi.co) if the first one does not answer. Private addresses are not sent. You can turn this off under **Settings → External services**.

## Development

### Project Structure

```
docs/                    # Screenshots
tests/                   # Automated tests (not needed on your server)
uploady/                 # Everything that you install
├── actions/             # Receive the forms and uploads of the website
├── admin/               # Admin panel
├── api/                 # REST API
├── assets/              # CSS, JavaScript and libraries
├── bin/                 # Command line scripts
├── components/          # Parts of pages
├── config/              # Configuration
├── languages/           # Translations
├── logic/               # Code that prepares the pages
├── modules/             # AdSense and Google Analytics
├── profile/             # Pages of a user, for example My Files
├── src/Uploady/         # Classes
│   ├── RequestGuard.php      # Checks the login, the role and the token of every action
│   ├── DatabaseUpgrade.php   # Updates the database
│   ├── FileAccess.php        # Passwords, blocks, expiry and download limits
│   ├── Uploader.php          # Checks and saves a file
│   ├── PartialUploads.php    # Uploads in several parts
│   ├── UploadRequests.php    # Links to receive files
│   ├── Storage.php           # Storage limits
│   ├── Cleanup.php           # Deletes expired files
│   └── ...
├── template/            # Emails
├── uploads/             # Uploaded files and your own settings
├── vendor/              # Composer packages
└── file.php             # Sends every uploaded file
```

There is also an interactive [architecture diagram](https://gitdiagram.com/farisc0de/uploady).

### Tests

The tests install a temporary copy of Uploady and use it like a visitor. They need PHP 8.2 or higher, the `gd` extension and a MySQL server. GitHub runs them for every pull request with PHP 8.2, 8.3 and 8.4.

```bash
cd tests
composer install
vendor/bin/phpunit
```

They use their own database called `uploady_test`, which is **deleted** before and after each run. The connection is `root` without a password on `127.0.0.1`. To change it, set `UPLOADY_TEST_DB_HOST`, `UPLOADY_TEST_DB_USER` and `UPLOADY_TEST_DB_PASS`.

### Contributing

Contributions are welcome! Please open a pull request, and add a test if you fix a bug or add a feature.

[AGENTS.md](AGENTS.md) explains how the code works and which rules it follows. It is for developers and for AI coding tools. Before you open a pull request, run these checks in `tests/`:

```bash
composer fix     # corrects the code style
composer check   # code style and PHPStan
vendor/bin/phpunit
```

## Roadmap

- [x] **v4.0:** new design with dark mode and right-to-left languages, file passwords, blocked files, reports, activity log, storage limits, brand color, automatic database updates
- [x] **v4.1:** short links, PDF preview, share buttons, tags, comments, replaceable API keys, faster search, protection against stolen sessions
- [x] **v4.2:** upload requests, uploads that continue, backup codes, automatic deletion, days until deletion for each role
- [ ] **Later:** S3 storage

The details of every version are in the [changelog](CHANGELOG.md).

## Security

Please report vulnerabilities [privately on GitHub](https://github.com/farisc0de/Uploady/security/advisories/new) or by email, not in a public issue. See [SECURITY.md](SECURITY.md).

## License

MIT License - see [LICENSE](LICENSE) for details.

Developed by Faris AL-Otaibi, 2024-2026
