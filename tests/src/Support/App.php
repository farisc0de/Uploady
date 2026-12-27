<?php

namespace Uploady\Tests\Support;

use PDO;
use RuntimeException;

/**
 * A fresh installation of Uploady that runs on the PHP web server
 *
 * The project is copied to a temporary folder and installed in its own database,
 * so the tests never touch your files, settings or data.
 */
final class App
{
    private const DATABASE = 'uploady_test';

    public const ADMIN = 'admin';
    public const PASSWORD = 'Passw0rd!';

    private static ?self $instance = null;

    public readonly string $url;
    public readonly PDO $db;

    private string $folder;

    /** @var resource */
    private $server;

    public static function get(): self
    {
        return self::$instance ??= new self();
    }

    private function __construct()
    {
        $this->folder = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'uploady-tests-' . getmypid();
        $this->url = 'http://127.0.0.1:' . $this->findFreePort();

        register_shutdown_function($this->stop(...));

        $this->copyProject();
        $this->createDatabase();
        $this->startServer();
        $this->install();
    }

    /**
     * The path of a file inside the running copy
     */
    public function path(string $file = ''): string
    {
        return "{$this->folder}/app/{$file}";
    }

    /**
     * Run a query and return the rows
     */
    public function query(string $sql, array $values = []): array
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($values);

        return $statement->columnCount() ? $statement->fetchAll() : [];
    }

    /**
     * Return the first column of the first row
     */
    public function value(string $sql, array $values = []): mixed
    {
        $rows = $this->query($sql, $values);

        return $rows ? reset($rows[0]) : null;
    }

    /**
     * Remove everything that a test created
     */
    public function reset(): void
    {
        $this->query('DELETE FROM users WHERE id <> 1');
        $this->query(
            'UPDATE users SET username = ?, email = ?, role = 3, is_active = 1, failed_login = 0, otp_status = 0 WHERE id = 1',
            [self::ADMIN, 'admin@example.com']
        );
        $this->query('DELETE FROM files');
        // Uploady creates it when it is needed
        $this->query('DROP TABLE IF EXISTS rate_limits');
        array_map('unlink', glob("{$this->folder}/mails/*"));
        $this->query("UPDATE settings SET setting_value = '0' WHERE setting_key IN
            ('public_upload', 'maintenance_mode', 'disable_signup', 'virus_scanner', 'smtp_status',
            'recaptcha_status')");
        $this->query("UPDATE settings SET setting_value = 'off' WHERE setting_key = 'captcha_service'");
        $this->query("UPDATE languages SET is_active = (language_code IN ('en', 'ar', 'it'))");

        array_map('unlink', glob($this->path('uploads/settings/{custom.*,languages/*}'), GLOB_BRACE));

        foreach (glob($this->path('uploads/*'), GLOB_ONLYDIR) as $folder) {
            if (basename($folder) !== 'settings') {
                $this->deleteFolder($folder);
            }
        }

        file_put_contents($this->logFile(), '');
    }

    /**
     * The emails since the last reset
     */
    public function mails(): array
    {
        return array_map('file_get_contents', glob("{$this->folder}/mails/*.eml"));
    }

    /**
     * Forget the errors that a test caused on purpose
     */
    public function ignoreErrors(): void
    {
        file_put_contents($this->logFile(), '');
    }

    /**
     * PHP errors since the last reset
     */
    public function phpErrors(): array
    {
        return array_values(preg_grep(
            '/PHP (Fatal|Parse|Warning|Deprecated|Notice)/',
            // Extensions that can't be loaded and requests that are too large are
            // reported by PHP before Uploady runs
            preg_grep('/PHP Startup|POST Content-Length/', file($this->logFile()) ?: [], PREG_GREP_INVERT)
        ));
    }

    private function logFile(): string
    {
        return "{$this->folder}/php.log";
    }

    private function copyProject(): void
    {
        $source = realpath(getenv('UPLOADY_TEST_SOURCE') ?: __DIR__ . '/../../../uploady');

        if (!$source) {
            throw new RuntimeException('The uploady folder was not found');
        }

        // The tests are configured with environment variables. If the config file
        // ignores them, the tests would run in your real database.
        $config = file_get_contents("{$source}/config/config.php");

        foreach (['HOST', 'USER', 'PASS', 'NAME'] as $name) {
            if (!preg_match("/^define\(\"DB_{$name}\", getenv\(\"UPLOADY_DB_{$name}\"\)/m", $config)) {
                throw new RuntimeException(
                    "DB_{$name} in config/config.php must use the UPLOADY_DB_{$name} variable to run the tests"
                );
            }
        }

        mkdir($this->folder);
        mkdir("{$this->folder}/sessions");
        mkdir("{$this->folder}/mails");
        file_put_contents($this->logFile(), '');
        $this->copyFolder($source, $this->path());

        $this->resetEnvironment();
    }

    /**
     * Restore the file that says that Uploady is not installed, like an update does
     */
    public function resetEnvironment(): void
    {
        $environment = $this->path('config/environment.php');
        file_put_contents($environment, preg_replace(
            "/(define\('ENVIRONMENT', |^\\\$environment = )'\w+'/m",
            "$1'installation'",
            file_get_contents($environment),
            1
        ));
    }

    private function copyFolder(string $from, string $to): void
    {
        mkdir($to);

        foreach (new \FilesystemIterator($from) as $item) {
            $name = $item->getFilename();

            // Uploaded files of the developer are not needed
            if (basename($from) === 'uploads' && $item->isDir() && $name !== 'settings') {
                continue;
            }

            $item->isDir()
                ? $this->copyFolder($item->getPathname(), "{$to}/{$name}")
                : copy($item->getPathname(), "{$to}/{$name}");
        }
    }

    private function createDatabase(): void
    {
        $this->db = new PDO(
            "mysql:host={$this->databaseSetting('HOST', '127.0.0.1')};charset=utf8mb4",
            $this->databaseSetting('USER', 'root'),
            $this->databaseSetting('PASS', ''),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
        );

        $this->db->exec('DROP DATABASE IF EXISTS ' . self::DATABASE);
        $this->db->exec('CREATE DATABASE ' . self::DATABASE . ' CHARACTER SET utf8mb4');
        $this->db->exec('USE ' . self::DATABASE);
    }

    private function databaseSetting(string $name, string $default): string
    {
        $value = getenv("UPLOADY_TEST_DB_{$name}");

        return $value === false ? $default : $value;
    }

    private function startServer(): void
    {
        $log = ['file', "{$this->folder}/server.log", 'a'];

        $this->server = proc_open(
            [
                PHP_BINARY,
                '-d', 'display_errors=0',
                '-d', 'log_errors=1',
                // Changes of the config file must be used at once
                '-d', 'opcache.enable=0',
                '-d', 'date.timezone=UTC',
                '-d', 'upload_max_filesize=2M',
                '-d', 'post_max_size=2M',
                // Some systems do not allow PHP to clean up the default folder
                '-d', "session.save_path={$this->folder}/sessions",
                '-d', "error_log={$this->logFile()}",
                '-d', sprintf("sendmail_path='\"%s\" \"%s\"'", PHP_BINARY, __DIR__ . '/sendmail.php'),
                '-S', substr($this->url, strlen('http://')),
                '-t', $this->path(),
                __DIR__ . '/router.php',
            ],
            [['pipe', 'r'], $log, $log],
            $pipes,
            $this->path(),
            [
                // Handle several requests at once. This is not supported on Windows
                'PHP_CLI_SERVER_WORKERS' => '4',
                'UPLOADY_DB_HOST' => $this->databaseSetting('HOST', '127.0.0.1'),
                'UPLOADY_DB_USER' => $this->databaseSetting('USER', 'root'),
                'UPLOADY_DB_PASS' => $this->databaseSetting('PASS', ''),
                'UPLOADY_DB_NAME' => self::DATABASE,
                'UPLOADY_SITE_URL' => $this->url,
                'UPLOADY_HASH_FILENAMES' => 'true',
                'UPLOADY_TEST_MAILS' => "{$this->folder}/mails",
                // Nothing listens there, so ClamAV is never available
                'UPLOADY_CLAMAV_SOCKET' => 'tcp://127.0.0.1:1',
            ] + getenv()
        );

        for ($i = 0; $i < 100; $i++) {
            if ($socket = @fsockopen('127.0.0.1', (int) parse_url($this->url, PHP_URL_PORT))) {
                fclose($socket);

                return;
            }

            usleep(100_000);
        }

        throw new RuntimeException('The web server did not start: ' . file_get_contents("{$this->folder}/server.log"));
    }

    private function install(): void
    {
        (new Browser($this->url))->post('install.php', [
            'username' => self::ADMIN,
            'email' => 'admin@example.com',
            'password' => self::PASSWORD,
        ]);

        if (!str_contains(file_get_contents($this->path('config/environment.php')), "'production'")) {
            throw new RuntimeException('The installation failed: ' . @file_get_contents($this->path('php_logs.log')));
        }
    }

    private function findFreePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $address = stream_socket_get_name($socket, false);
        fclose($socket);

        return (int) substr($address, strrpos($address, ':') + 1);
    }

    private function stop(): void
    {
        if (isset($this->server)) {
            proc_terminate($this->server);
            proc_close($this->server);
        }

        if (isset($this->db)) {
            $this->db->exec('DROP DATABASE IF EXISTS ' . self::DATABASE);
        }

        if (is_dir($this->folder)) {
            $this->deleteFolder($this->folder);
        }
    }

    private function deleteFolder(string $folder): void
    {
        foreach (new \FilesystemIterator($folder) as $item) {
            $item->isDir() ? $this->deleteFolder($item->getPathname()) : unlink($item->getPathname());
        }

        rmdir($folder);
    }
}
