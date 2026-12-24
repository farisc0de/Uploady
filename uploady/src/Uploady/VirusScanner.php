<?php

namespace Uploady;

use Farisc0de\PhpFileUploading\Security\ClamAvScanner;
use Farisc0de\PhpFileUploading\Security\NullScanner;
use Farisc0de\PhpFileUploading\Security\ScanResult;
use Farisc0de\PhpFileUploading\Security\VirusScannerInterface;

/**
 * Scan uploaded files with ClamAV
 *
 * The content of the file is sent to clamd. Sending the path does not work on
 * most servers, because clamd can't read the temporary files of the web server.
 *
 * @package Uploady
 * @version 3.0.x
 * @author fariscode <farisksa79@gmail.com>
 * @license MIT
 * @link https://github.com/farisc0de/Uploady
 */
class VirusScanner implements VirusScannerInterface
{
    /**
     * Seconds to wait for clamd
     */
    private const TIMEOUT = 120;

    /**
     * The address of clamd
     *
     * @var string
     */
    private string $address;

    /**
     * Virus scanner class constructor
     *
     * @param string|null $address
     *  The path of a socket, or an address like tcp://localhost:3310
     * @return void
     */
    public function __construct(?string $address = null)
    {
        $address ??= getenv("UPLOADY_CLAMAV_SOCKET") ?: "/var/run/clamav/clamd.sock";

        $this->address = str_contains($address, "://") ? $address : "unix://{$address}";
    }

    /**
     * Get the scanner that is selected in the settings
     *
     * @param array $settings
     *  The website settings
     * @return VirusScannerInterface
     *  Return a scanner that accepts all files if the virus scanner is disabled
     */
    public static function fromSettings($settings): VirusScannerInterface
    {
        return ($settings['virus_scanner'] ?? null) == '1' ? new self() : new NullScanner();
    }

    /**
     * Scan a file
     *
     * @param string $filePath
     *  The path of the file
     * @return ScanResult
     *  Return if the file is clean or infected
     * @throws \RuntimeException
     *  Throw RuntimeException if the file can't be scanned, so it is never accepted
     */
    public function scan(string $filePath): ScanResult
    {
        $reply = $this->send("INSTREAM", $filePath);

        if (preg_match('/^stream: OK$/', $reply)) {
            return ScanResult::clean($filePath);
        }

        if (preg_match('/^stream: (.+) FOUND$/', $reply, $matches)) {
            return ScanResult::infected($filePath, $matches[1]);
        }

        // Use the slower command-line scanner if clamd is not running or if the
        // file is larger than its StreamMaxLength
        $result = (new ClamAvScanner())->scan($filePath);

        if ($result->isClean() || $result->isInfected()) {
            return $result;
        }

        error_log(sprintf(
            "Uploady blocked an upload because it could not be scanned: clamd: %s, clamscan: %s",
            $reply ?: "no reply from {$this->address}",
            $result->getErrorMessage()
        ));

        throw new \RuntimeException("The file could not be scanned for viruses");
    }

    /**
     * Check if files can be scanned
     *
     * @return bool
     *  Return true if clamd or the command-line scanner is available
     */
    public function isAvailable(): bool
    {
        return $this->send("PING") === "PONG" || (new ClamAvScanner())->isAvailable();
    }

    /**
     * Get the version of ClamAV
     *
     * @return string
     *  Return the version or an empty string if clamd is not running
     */
    public function getVersion(): string
    {
        return $this->send("VERSION");
    }

    /**
     * Send a command to clamd
     *
     * @param string $command
     *  The name of the command
     * @param string|null $filePath
     *  The path of the file to send after the command
     * @return string
     *  Return the reply or an empty string if there is none
     */
    private function send($command, $filePath = null): string
    {
        $socket = @stream_socket_client($this->address, $code, $message, 5);

        if (!$socket) {
            return "";
        }

        stream_set_timeout($socket, self::TIMEOUT);

        $connected = @fwrite($socket, "z{$command}\0");

        if ($filePath !== null) {
            $file = fopen($filePath, "rb");

            // clamd closes the connection when the file is too large
            while ($connected && ($chunk = fread($file, 65536)) !== false && $chunk !== "") {
                $connected = $this->write($socket, pack("N", strlen($chunk)) . $chunk);
            }

            fclose($file);

            if ($connected) {
                $this->write($socket, pack("N", 0));
            }
        }

        $reply = (string) @stream_get_contents($socket);

        fclose($socket);

        return trim($reply, "\0\r\n ");
    }

    /**
     * Write all the data to the socket
     *
     * @param resource $socket
     *  The connection to clamd
     * @param string $data
     *  The data to write
     * @return bool
     *  Return false if the connection is closed
     */
    private function write($socket, $data): bool
    {
        while ($data !== "") {
            $written = @fwrite($socket, $data);

            if (!$written) {
                return false;
            }

            $data = substr($data, $written);
        }

        return true;
    }
}
