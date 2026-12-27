<div align="center">
<a href="https://ibb.co/LXPzsfRs"><img src="https://raw.githubusercontent.com/farisc0de/Uploady/refs/heads/main/uploady_logo.png" alt="Uploady Logo" border="0" /></a>
</div>

![](https://img.shields.io/github/license/farisc0de/Uploady) ![](https://img.shields.io/github/v/release/farisc0de/Uploady) ![](https://img.shields.io/github/repo-size/farisc0de/Uploady) ![](https://img.shields.io/badge/PHP-777BB4?style=for-the-badge&logo=php&logoColor=white) [![Quality Gate Status](https://sonarcloud.io/api/project_badges/measure?project=farisc0de_Uploady&metric=alert_status)](https://sonarcloud.io/summary/new_code?id=farisc0de_Uploady) [![Architecture diagram](https://gitdiagram.com/diagram-badge.svg)](https://gitdiagram.com/farisc0de/uploady?utm_source=readme&utm_medium=badge)

# Uploady

Uploady is a modern, secure file uploader script with multi-file upload support.

It comes with more than 20 features and you can set it up in less than 5 minutes.

Built with PHP 8.x and MySQL, featuring a modern Bootstrap 5.3 UI.

Free and open source under the MIT license.

## Features

- **Multi-File Upload** - Drag and drop support with progress tracking
- **5 Protection Levels**
  - MIME type validation
  - Extension whitelist
  - File size limits (role-based)
  - Forbidden filename blocking
  - ClamAV virus scanning (optional)
- **Admin Panel** - Charts, stats, and complete file management
- **Role-based Access** - User roles with limits for the file size and the storage
- **Upload Requests** - Send a link, and people without an account can upload files into yours. With an optional password, last day and number of files
- **Account Security** - Two-factor authentication with backup codes, trusted devices, login lockout, and reCAPTCHA
- **Data Collection** - IP address, browser, OS, and country detection
- **Localization** - English, Arabic, Spanish, Italian, and Russian, with support for more languages and RTL
- **Customization** - Brand color, logo, favicon, custom CSS/JS, AdSense, and Google Analytics
- **Short Links** - Every file has a link like `https://yourdomain.com/?f=Kx7mQ2pR9b`
- **Preview** - Images, videos, music and PDF files open on the download page
- **File Passwords** - Visitors have to enter a password before they can see or download a file
- **Blocked Files** - Admins can block a file, so nobody can open it or upload it again
- **File Management** - Files expire after X days or X downloads, also when someone uses the direct link. Downloads can be resumed
- **Pages System** - Create and manage custom pages
- **Report Abuse** - Visitors can report files, with spam protection. Admins get an email and can block or delete the file, or dismiss the report
- **Activity Log** - See who logged in, changed settings, or blocked and deleted files, and from which IP address
- **Maintenance Mode** - Close the site for visitors while you work on it
- **Sharing** - Share a file with the menu of your device, WhatsApp, Telegram, social media or by email, without scripts from other websites
- **Tags** - Organize your files with private tags, also several files at once
- **Comments** - Users can comment on a file. The owner can delete comments or turn them off
- **API Access** - RESTful API with API key authentication

## Project Structure

```
tests/                 # Automated tests (not needed on your server)
uploady/
├── actions/           # AJAX action handlers (upload, delete, etc.)
├── admin/             # Admin panel pages and settings
├── api/               # REST API endpoints
├── assets/            # CSS, JS, and static assets
├── bin/               # Command line scripts
├── components/        # Reusable PHP components
├── config/            # Configuration files
├── languages/         # Language translation files
├── logic/             # Business logic handlers
├── modules/           # Feature modules
├── profile/           # User profile pages
├── src/Uploady/       # Core application classes
│   ├── Handler/       # Upload and file handlers
│   ├── API.php        # REST API
│   ├── Auth.php       # Authentication
│   ├── Database.php   # Database wrapper
│   ├── FileTypes.php  # Supported file types and size limits
│   ├── Mailer.php     # Email functionality
│   ├── Role.php       # Role management
│   ├── Settings.php   # Application settings
│   ├── User.php       # User management
│   ├── Utils.php      # Utility functions
│   └── VirusScanner.php # ClamAV scanning
├── template/          # Email templates
├── uploads/           # User uploaded files
└── vendor/            # Composer dependencies
```

## Screenshots

| Home page | Download page |
| --- | --- |
| ![Home page with the upload box](docs/screenshots/home.png) | ![Download page with a preview](docs/screenshots/download.png) |
| **My Files** | **Admin panel** |
| ![List of the files of a user](docs/screenshots/my-files.png) | ![Dashboard of the admin panel](docs/screenshots/admin.png) |

## Architecture Diagram

[![Architecture diagram of farisc0de/uploady](https://gitdiagram.com/farisc0de/uploady/diagram.png)](https://gitdiagram.com/farisc0de/uploady?utm_source=readme&utm_medium=picture)

<img width="8460" height="4732" alt="farisc0de-Uploady-diagram" src="https://github.com/user-attachments/assets/54546cc0-8eb0-4485-b401-518ec28c0b02" />


## Requirements

- PHP 8.2 or higher
- MySQL 5.7 or higher. The database user needs the permissions `SELECT`, `INSERT`, `UPDATE`, `DELETE`, `CREATE`, `ALTER` and `INDEX`
- Apache with `mod_rewrite` and `mod_headers`, and `AllowOverride All`, or [Nginx with extra rules](#nginx)
- Required PHP extensions: `pdo`, `pdo_mysql`, `gd`, `fileinfo`, `iconv`, `json`, `mbstring`
- Optional: the `openssl` PHP extension for encrypted SMTP
- Optional: ClamAV for virus scanning

## Installation

### Standard Installation

1. Upload the content of the `uploady/` directory to your server. The Composer packages are included
2. Create an empty MySQL database
3. Modify `config/config.php` with your database credentials and the address of your website:

```php
define("DB_HOST", "localhost");
define("DB_USER", "your_username");
define("DB_PASS", "your_password");
define("DB_NAME", "uploady");
define("SITE_URL", "https://yourdomain.com/");
```

You can also keep the file as it is and set the [environment variables](#configuration).

4. Allow the web server to write to these files and directories:

```bash
chmod 775 uploads/ uploads/settings/
chmod 664 config/config.php config/environment.php
```

5. Navigate to `install.php` in your browser
6. Follow the installation wizard
7. Delete `install.php` after successful installation
8. Log in, open **Edit Settings** in the admin panel, and set up your email. Use **Send Test Email** to check it, because new users activate their account by email. If an email gets lost, they can request a new one on the login page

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

4. Open `http://localhost:8080/install.php` and follow the installation wizard

Set `UPLOADY_PORT` to use another port, and `UPLOADY_UPLOADS_PATH` to store the uploaded files in a directory of the host.

The images are also published as [`ghcr.io/farisc0de/uploady`](https://github.com/farisc0de/Uploady/pkgs/container/uploady).

## Configuration

Uploady reads these environment variables. If you don't use them, change the values in `config/config.php`.

| Variable | Default | Description |
| --- | --- | --- |
| `UPLOADY_DB_HOST` | `localhost` | Database server |
| `UPLOADY_DB_USER` | `root` | Database user |
| `UPLOADY_DB_PASS` | | Database password |
| `UPLOADY_DB_NAME` | `uploady` | Database name |
| `UPLOADY_SITE_URL` | `http://localhost/` | Address of your website |
| `UPLOADY_MAX_SIZE` | `1 GB` | Upload limit that is shown to guests |
| `UPLOADY_UPLOAD_FOLDER` | `uploads` | Directory of the uploaded files |
| `UPLOADY_HASH_FILENAMES` | `true` | Set it to `false` to keep the original filenames in the direct links |
| `UPLOADY_CLAMAV_SOCKET` | `/var/run/clamav/clamd.sock` | [Socket or address of ClamAV](#configure-uploady-for-clamav). It is not in `config/config.php` |

The size and storage limits of the roles are in the admin panel. All guests share the storage limit of their role.

The upload page sends large files in parts of 5 MB or less, so they can be larger than `upload_max_filesize` and `post_max_size` in your `php.ini`, and an upload continues after a lost connection. The API and browsers without JavaScript send a file in one piece, so PHP must allow its whole size.

## Custom CSS and JavaScript

Add your own code in the admin panel under **Custom code**. It is saved in `uploads/settings/`, so updates keep it. Do not change the files in `assets/`, because an update replaces them.

- For the main color, use the brand color in the settings. For other changes of the design, use the variables in `assets/css/app.css`. They are less likely to change in an update than the structure of a page
- JavaScript does not run on pages where people enter a password or a security code, for example the login and the account page. CSS is used on every public page
- The admin panel never uses your code
- If your code breaks the website, open `/login.php?safe=1`. It turns your code off, but only for you

## Updating

1. Read the [release notes](https://github.com/farisc0de/Uploady/releases) of all versions after yours
2. **Back up your files and your database.** Uploady updates the database, and an older version may not work with it any more
3. **If you update from v3.1.9 or earlier**, copy your own code and the languages that you changed, because they moved:
   - `assets/css/custom.css` and `assets/js/custom.js` to `uploads/settings/`
   - The changed files of `languages/` to `uploads/settings/languages/`
4. Delete the old files and upload the new ones, so no outdated files stay on the server. **Keep** these:
   - `config/config.php`, and `config/environment.php` if you changed it
   - `uploads/`. It also has your logo, your custom code and your changes to the translations, in `uploads/settings/`
5. If you changed the `.htaccess` file, add your changes to the new one
6. Open the admin panel. This updates the database, which can take a few minutes on large websites

If the database user is not allowed to change tables, the admin panel shows the missing permission and the SQL code that you can run yourself. Visitors can use the website in the meantime.

With Docker, run this in the `uploady/` directory:

```bash
git pull
docker compose up -d --build
```

The database, the uploaded files, your custom code and your changes to the translations are kept.

**If you update from v3.1.9 or earlier**, custom code and translations are still inside the container. Before you update, copy them to the upload folder. Replace `en.json` with the languages that you changed:

```bash
docker exec -w /var/www/html uploady sh -c 'mkdir -p uploads/settings/languages && cp assets/js/custom.js assets/css/custom.css uploads/settings/ && cp languages/en.json uploads/settings/languages/'
```

## ClamAV Integration (Optional)

Uploady supports ClamAV for real-time virus scanning of uploaded files.

### Installing ClamAV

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

### Update Virus Definitions

```bash
sudo freshclam
```

### Configure Uploady for ClamAV

In your admin panel, enable the "Virus Scanner" option. The settings page shows a warning if Uploady can't connect to ClamAV.

When the option is enabled, files that can't be scanned are **not accepted**. If ClamAV stops, uploads are blocked until it runs again or you disable the option.

Uploady connects to `/var/run/clamav/clamd.sock`. To use another socket or a ClamAV server, set the `UPLOADY_CLAMAV_SOCKET` environment variable:

```bash
UPLOADY_CLAMAV_SOCKET=/run/clamd.scan/clamd.sock  # CentOS/RHEL
UPLOADY_CLAMAV_SOCKET=tcp://clamav:3310           # another server or container
```

If you allow large files, set `StreamMaxLength` in `clamd.conf` to at least your largest upload size limit. Larger files are only accepted if the `clamscan` command is installed.

### Verify ClamAV is Running

```bash
# Check socket exists
ls -la /var/run/clamav/clamd.sock

# Test ClamAV. It must report a virus
echo 'X5O!P%@AP[4\PZX54(P^)7CC)7}$EICAR-STANDARD-ANTIVIRUS-TEST-FILE!$H+H*' | clamdscan -
```

## Deleting Expired Files

Files that reached their last day or their download limit can't be opened any more. Uploady deletes them about once an hour while people visit the website, so you do not have to set anything up.

If they must be deleted on time without visitors, run this script in a scheduled task. Use the user of the web server, for example with `sudo crontab -u www-data -e`:

```
*/15 * * * * php /path/to/uploady/bin/delete-expired-files.php > /dev/null
```

With Docker, add this to the crontab of the host:

```
*/15 * * * * docker exec uploady php /var/www/html/bin/delete-expired-files.php > /dev/null
```

In the admin panel, you can choose for each role after how many days new files are deleted, for example 7 days for guests. Users can choose a shorter time, but not a longer one. Files that were uploaded before are not changed.

## Finding Leftover Files

Versions before v3.1.5 removed a deleted file from the database but could leave it on disk, still reachable by its direct link. To list those files, run this in the `uploady/` directory:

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

The response has the status `201`:

```json
{
  "filename": "stored_filename.jpg",
  "filehash": "b94d27b9934d3e08...",
  "filesize": "1.50 MB",
  "uploaddate": "2026-12-24 12:00:00",
  "filemime": "image/jpeg",
  "user_id": "xyz789...",
  "file_id": "abc123...",
  "qrcode": "https://quickchart.io/qr?text=...",
  "shortlink": "https://yourdomain.com/?f=Kx7mQ2pR9b",
  "downloadlink": "https://yourdomain.com/download.php?file_id=abc123...",
  "directlink": "https://yourdomain.com/uploads/xyz789.../stored_filename.jpg",
  "deletelink": "https://yourdomain.com/delete.php?file_id=abc123...&user_id=xyz789...",
  "editlink": "https://yourdomain.com/edit.php?file_id=abc123...&user_id=xyz789..."
}
```

### Get a File

```bash
curl 'https://yourdomain.com/api/list/abc123...'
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

## Wiki

- [How to install on shared hosting](https://github.com/farisc0de/Uploady/wiki/How-to-Install-on-a-shared-hosting)
- [How to install with Docker](https://github.com/farisc0de/Uploady/wiki/How-to-install-using-Docker)

## Roadmap

### v4.0

- [x] New design for the website, the admin panel and the installer, with Bootstrap 5.3.9
- [x] Dark mode, right-to-left languages and phones on every page
- [x] No files from other servers, except for optional services like reCAPTCHA
- [x] PhpFileUpload refactor
- [x] ClamAV malware scanning support
- [x] Upload page with progress for every file, cancel and try again
- [x] Preview of images, videos and music on the download page
- [x] File passwords
- [x] Blocked files
- [x] Report abuse dashboard
- [x] Activity log
- [x] Storage limits for each role
- [x] Brand color
- [x] Automatic database updates

### v4.1

- [x] Preview of PDF files on the download page
- [x] Short URL generation
- [x] Share files by email, with messengers and on social media
- [x] File tagging system
- [x] File comments

### Later versions

- [ ] S3 Bucket integration

## Tests

The tests install a temporary copy of Uploady and use it like a visitor. They need PHP 8.2, the `gd` extension and a MySQL server, and they run on GitHub for every pull request.

```bash
cd tests
composer install
vendor/bin/phpunit
```

They use their own database called `uploady_test`, which is **deleted** before and after each run. The connection is `root` without a password on `127.0.0.1`. To change it, set `UPLOADY_TEST_DB_HOST`, `UPLOADY_TEST_DB_USER` and `UPLOADY_TEST_DB_PASS`.

## Contributing

Contributions are welcome! Please feel free to submit a Pull Request, and add a test if you fix a bug.

## Security

Please report vulnerabilities [privately on GitHub](https://github.com/farisc0de/Uploady/security/advisories/new) or by email. See [SECURITY.md](SECURITY.md).

## License

MIT License - see [LICENSE](LICENSE) for details.

## Copyright

Developed by Faris AL-Otaibi - 2024-2026
