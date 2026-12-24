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
- **Role-based Access** - User roles with configurable upload size limits
- **Data Collection** - IP address, browser, OS, and country detection
- **Localization** - Multi-language support with RTL compatibility
- **Customization** - Custom CSS/JS, logo, favicon, AdSense, and Google Analytics
- **File Management** - Auto-delete after X days or X downloads
- **Pages System** - Create and manage custom pages
- **Report Abuse** - Built-in abuse reporting system
- **Social Sharing** - Share uploaded files on social media
- **API Access** - RESTful API with API key authentication

## Project Structure

```
uploady/
├── actions/           # AJAX action handlers (upload, delete, etc.)
├── admin/             # Admin panel pages and settings
├── api/               # REST API endpoints
├── assets/            # CSS, JS, and static assets
├── components/        # Reusable PHP components
├── config/            # Configuration files
├── languages/         # Language translation files
├── logic/             # Business logic handlers
├── modules/           # Feature modules
├── profile/           # User profile pages
├── src/Uploady/       # Core application classes
│   ├── Handler/       # Upload and file handlers
│   ├── Auth.php       # Authentication
│   ├── Database.php   # Database wrapper
│   ├── Mailer.php     # Email functionality
│   ├── Role.php       # Role management
│   ├── Settings.php   # Application settings
│   ├── User.php       # User management
│   └── Utils.php      # Utility functions
├── uploads/           # User uploaded files
└── vendor/            # Composer dependencies
```

## Screenshots

![](https://i.imgur.com/jALS2DN.png)

![](https://i.imgur.com/fTe1FCZ.png)

## Architecture Diagram

[![Architecture diagram of farisc0de/uploady](https://gitdiagram.com/farisc0de/uploady/diagram.png)](https://gitdiagram.com/farisc0de/uploady?utm_source=readme&utm_medium=picture)

<img width="8460" height="4732" alt="farisc0de-Uploady-diagram" src="https://github.com/user-attachments/assets/54546cc0-8eb0-4485-b401-518ec28c0b02" />


## Requirements

- PHP 8.2 or higher
- MySQL 5.7 or higher
- Composer
- Required PHP extensions: `pdo`, `pdo_mysql`, `gd`, `fileinfo`, `json`, `mbstring`
- Optional: ClamAV for virus scanning

## Installation

### Standard Installation

1. Upload all files to your server
2. Run `composer install` in the `uploady/` directory
3. Modify `config/config.php` with your database credentials:

```php
define("DB_HOST", "localhost");
define("DB_USER", "your_username");
define("DB_PASS", "your_password");
define("DB_NAME", "uploady");
define("SITE_URL", "https://yourdomain.com/");
```

4. Set directory permissions:

```bash
chmod 755 -R uploady/
chmod 775 uploady/uploads/
chmod 775 uploady/storage/
```

5. Navigate to `install.php` in your browser
6. Follow the installation wizard
7. Delete `install.php` after successful installation

### Nginx

Nginx does not read the `.htaccess` files of Uploady. Without these rules, an uploaded SVG file can run scripts on your website:

```nginx
# Uploaded files must not run scripts on your website
location ^~ /uploads/ {
    add_header X-Content-Type-Options "nosniff" always;
    add_header Content-Security-Policy "default-src 'none'; img-src 'self' data:; media-src 'self'; style-src 'unsafe-inline'; sandbox" always;

    # Browsers can't open PDF files with a sandbox policy
    location ~* \.pdf$ {
        add_header X-Content-Type-Options "nosniff" always;
    }
}

# Logs can contain email addresses and server details
location ~* \.log$ {
    deny all;
}

location /api/ {
    try_files $uri /api/index.php?$query_string;
}
```

Put them before the `location` of your PHP files. If you changed the upload folder, use its name instead of `uploads`.

### Docker Deployment

1. Clone the repository:

```bash
git clone https://github.com/farisc0de/Uploady
cd Uploady/
```

2. Update `config/config.php` for Docker:

```php
define("DB_HOST", "db");
define("DB_USER", "uploady");
define("DB_PASS", "uploady");
define("DB_NAME", "uploady");
```

3. Build and run:

```bash
docker-compose up -d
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

# Test ClamAV
echo "X5O!P%@AP[4\PZX54(P^)7CC)7}$EICAR-STANDARD-ANTIVIRUS-TEST-FILE!$H+H*" | clamdscan -
```

## Finding Leftover Files

Older versions removed a deleted file from the database but could leave it on disk, still reachable by its direct link. To list those files, run this in the `uploady/` directory:

```bash
php bin/list-orphaned-files.php > orphaned-files.txt
```

With Docker:

```bash
docker exec uploady php /var/www/html/bin/list-orphaned-files.php > orphaned-files.txt
```

The script only lists files. Review the list and make a backup before you delete anything.

## API Usage

### Upload a File

```bash
curl --location 'https://yourdomain.com/api/upload' \
--header 'X-API-KEY: your_api_key_here' \
--form 'file=@"/path/to/your/file.jpg"'
```

### Response

```json
{
  "filename": "original_name.jpg",
  "filehash": "hashed_filename.jpg",
  "filesize": "1.5 MB",
  "uploaddate": "2025-01-23 12:00:00",
  "fileurl": "https://yourdomain.com/uploads/user_id/hashed_filename.jpg",
  "filetype": "image/jpeg",
  "file_id": "abc123...",
  "user_id": "xyz789..."
}
```

## Wiki

- [How to install on shared hosting](https://github.com/farisc0de/Uploady/wiki/How-to-Install-on-a-shared-hosting)
- [How to install with Docker](https://github.com/farisc0de/Uploady/wiki/How-to-install-using-Docker)

## Roadmap (v4.0)

- [x] PhpFileUpload refactor
- [x] Upgrade Bootstrap to 5.3.3
- [x] Modernize the UI
- [x] ClamAV malware scanning support
- [ ] Report abuse dashboard
- [ ] S3 Bucket integration (PhpFileUploading supports it, but not implemented yet in Uploady)
- [ ] File tagging system (In Progress)
- [ ] Short URL generation (In Progress)
- [ ] File preview (PDF, video, audio players)
- [ ] File comments/notes
- [ ] Email file sharing

## Tests

The tests install a temporary copy of Uploady and use it like a visitor. They need PHP 8.2, the `gd` extension and a MySQL server, and they run on GitHub for every pull request.

```bash
cd tests
composer install
vendor/bin/phpunit
```

They use their own database called `uploady_test`, which is **deleted** before and after each run. The connection is `root` without a password on `127.0.0.1`. To change it, set `UPLOADY_TEST_DB_HOST`, `UPLOADY_TEST_DB_USER` and `UPLOADY_TEST_DB_PASS`.

## Contributing

Contributions are welcome! Please feel free to submit a Pull Request.

## License

MIT License - see [LICENSE](LICENSE) for details.

## Copyright

Developed by Faris AL-Otaibi - 2024-2025
