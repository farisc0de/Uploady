<?php

namespace Farisc0de\PhpFileUploading\Security;

use Farisc0de\PhpFileUploading\Logging\LoggerAwareTrait;

/**
 * ClamAV virus scanner implementation
 * 
 * Supports both clamd socket connection and clamscan command-line tool.
 *
 * @package PhpFileUploading
 */
class ClamAvScanner implements VirusScannerInterface
{
    use LoggerAwareTrait;

    private ?string $socketPath;
    private ?string $host;
    private ?int $port;
    private ?string $clamscanPath;
    private int $timeout;

    /**
     * @param string|null $socketPath Path to clamd socket (e.g., /var/run/clamav/clamd.sock)
     * @param string|null $host Clamd host for TCP connection
     * @param int|null $port Clamd port for TCP connection
     * @param string|null $clamscanPath Path to clamscan binary (fallback)
     * @param int $timeout Connection timeout in seconds
     */
    public function __construct(
        ?string $socketPath = null,
        ?string $host = null,
        ?int $port = null,
        ?string $clamscanPath = null,
        int $timeout = 30
    ) {
        $this->socketPath = $socketPath;
        $this->host = $host;
        $this->port = $port;
        $this->clamscanPath = $clamscanPath ?? $this->findClamscan();
        $this->timeout = $timeout;
    }

    public function scan(string $filePath): ScanResult
    {
        if (!file_exists($filePath)) {
            return ScanResult::error($filePath, 'File not found');
        }

        if (!is_readable($filePath)) {
            return ScanResult::error($filePath, 'File is not readable');
        }

        $startTime = microtime(true);

        // Try socket connection first
        if ($this->socketPath || ($this->host && $this->port)) {
            $result = $this->scanViaSocket($filePath);
            if ($result !== null) {
                $result->addMetadata('scan_time', microtime(true) - $startTime);
                return $result;
            }
        }

        // Fall back to command-line tool
        if ($this->clamscanPath) {
            $result = $this->scanViaCommand($filePath);
            $result->addMetadata('scan_time', microtime(true) - $startTime);
            return $result;
        }

        return ScanResult::error($filePath, 'No scanner available');
    }

    public function isAvailable(): bool
    {
        // Check socket
        if ($this->socketPath && file_exists($this->socketPath)) {
            return true;
        }

        // Check TCP connection
        if ($this->host && $this->port) {
            $socket = @fsockopen($this->host, $this->port, $errno, $errstr, 1);
            if ($socket) {
                fclose($socket);
                return true;
            }
        }

        // Check command-line tool
        if ($this->clamscanPath && is_executable($this->clamscanPath)) {
            return true;
        }

        return false;
    }

    public function getVersion(): string
    {
        // Try to get version via socket
        if ($this->socketPath || ($this->host && $this->port)) {
            $version = $this->sendCommand('VERSION');
            if ($version) {
                return trim($version);
            }
        }

        // Try command-line
        if ($this->clamscanPath && is_executable($this->clamscanPath)) {
            $output = [];
            exec($this->clamscanPath . ' --version 2>&1', $output);
            if (!empty($output)) {
                return trim($output[0]);
            }
        }

        return 'ClamAV (version unknown)';
    }

    /**
     * Scan file via clamd socket
     *
     * The contents are streamed instead of sending the path, because clamd may run on another host
     * and usually has no permission to read PHP's temporary upload files.
     */
    private function scanViaSocket(string $filePath): ?ScanResult
    {
        $file = fopen($filePath, 'rb');
        if ($file === false) {
            return ScanResult::error($filePath, 'File could not be opened');
        }

        try {
            $response = $this->sendCommand('INSTREAM', $file);
        } finally {
            fclose($file);
        }

        if ($response === null) {
            return null;
        }

        $response = trim($response);
        $this->logDebug('ClamAV response: {response}', ['response' => $response]);

        if ($response === '') {
            return ScanResult::error($filePath, 'No response from ClamAV');
        }

        // Parse response
        // Format: stream: OK or stream: VirusName FOUND
        if (preg_match('/:\s*(.+)\s+FOUND$/i', $response, $matches)) {
            return ScanResult::infected($filePath, trim($matches[1]));
        }

        if (preg_match('/:\s*OK$/i', $response)) {
            return ScanResult::clean($filePath);
        }

        if (preg_match('/^(?:stream:\s*)?(.+)\s+ERROR$/i', $response, $matches)) {
            return ScanResult::error($filePath, trim($matches[1]));
        }

        return ScanResult::error($filePath, 'Unknown response: ' . $response);
    }

    /**
     * Scan file via clamscan command
     */
    private function scanViaCommand(string $filePath): ScanResult
    {
        $escapedPath = escapeshellarg($filePath);
        $command = $this->clamscanPath . ' --no-summary ' . $escapedPath . ' 2>&1';

        $output = [];
        $returnCode = 0;
        exec($command, $output, $returnCode);

        $outputStr = implode("\n", $output);

        $this->logDebug('clamscan output: {output}, return code: {code}', [
            'output' => $outputStr,
            'code' => $returnCode
        ]);

        // Return codes: 0 = clean, 1 = virus found, 2 = error
        switch ($returnCode) {
            case 0:
                return ScanResult::clean($filePath);

            case 1:
                // Extract virus name
                if (preg_match('/:\s*(.+)\s+FOUND/i', $outputStr, $matches)) {
                    return ScanResult::infected($filePath, trim($matches[1]));
                }
                return ScanResult::infected($filePath, 'Unknown virus');

            default:
                return ScanResult::error($filePath, $outputStr ?: 'Scan failed');
        }
    }

    /**
     * Send command to clamd
     *
     * @param resource|null $file File to stream after the command
     * @return string|null The response, empty if clamd did not answer, or null if the connection failed
     */
    private function sendCommand(string $command, $file = null): ?string
    {
        $socket = $this->connect();
        if ($socket === null) {
            return null;
        }

        try {
            $this->writeAll($socket, "n{$command}\n");

            if ($file !== null && !$this->streamFile($socket, $file)) {
                return '';
            }

            $response = '';
            while (!feof($socket)) {
                $chunk = @fread($socket, 4096);
                if ($chunk === false || ($chunk === '' && stream_get_meta_data($socket)['timed_out'])) {
                    break;
                }
                $response .= $chunk;
            }

            return $response;
        } finally {
            fclose($socket);
        }
    }

    /**
     * Send file contents as length-prefixed chunks, ended by an empty chunk
     *
     * @param resource $socket
     * @param resource $file
     * @return bool False if the file could not be read completely
     */
    private function streamFile($socket, $file): bool
    {
        while (!feof($file)) {
            $chunk = fread($file, 65536);
            if ($chunk === false) {
                return false;
            }

            // clamd stops reading once its size limit is exceeded, but still sends a response
            if ($chunk !== '' && !$this->writeAll($socket, pack('N', strlen($chunk)) . $chunk)) {
                return true;
            }
        }

        $this->writeAll($socket, pack('N', 0));

        return true;
    }

    /**
     * @param resource $socket
     */
    private function writeAll($socket, string $data): bool
    {
        while ($data !== '') {
            $written = @fwrite($socket, $data);
            if ($written === false || $written === 0) {
                return false;
            }
            $data = substr($data, $written);
        }

        return true;
    }

    /**
     * Connect to clamd
     */
    private function connect()
    {
        $socket = false;

        // Try Unix socket
        if ($this->socketPath) {
            $socket = @fsockopen('unix://' . $this->socketPath, -1, $errno, $errstr, $this->timeout);
        }

        // Try TCP connection
        if ($socket === false && $this->host && $this->port) {
            $socket = @fsockopen($this->host, $this->port, $errno, $errstr, $this->timeout);
        }

        if ($socket === false) {
            $this->logError('Failed to connect to ClamAV: {error}', ['error' => $errstr ?? 'Unknown error']);
            return null;
        }

        stream_set_timeout($socket, $this->timeout);
        return $socket;
    }

    /**
     * Find clamscan binary
     */
    private function findClamscan(): ?string
    {
        $paths = [
            '/usr/bin/clamscan',
            '/usr/local/bin/clamscan',
            '/opt/clamav/bin/clamscan',
        ];

        foreach ($paths as $path) {
            if (is_executable($path)) {
                return $path;
            }
        }

        // Try which command
        $output = [];
        exec('which clamscan 2>/dev/null', $output);
        if (!empty($output) && is_executable($output[0])) {
            return $output[0];
        }

        return null;
    }
}
