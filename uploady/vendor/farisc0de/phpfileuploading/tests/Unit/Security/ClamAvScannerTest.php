<?php

namespace Farisc0de\PhpFileUploading\Tests\Unit\Security;

use Farisc0de\PhpFileUploading\Security\ClamAvScanner;
use Farisc0de\PhpFileUploading\Security\ScanResult;
use PHPUnit\Framework\TestCase;

class ClamAvScannerTest extends TestCase
{
    /**
     * Scan a file with a fake clamd that speaks INSTREAM and only answers if it received the exact contents
     */
    private function scanWithServerReply(?string $reply, string $contents = 'hello', int $timeout = 5): ScanResult
    {
        $code = '$s = stream_socket_server("tcp://127.0.0.1:0"); echo stream_socket_get_name($s, false), "\n";'
            . '$c = stream_socket_accept($s, 10); $command = fgets($c); $data = "";'
            . 'while ($n = unpack("N", stream_get_contents($c, 4))[1]) { $data .= stream_get_contents($c, $n); }'
            . 'if ($command !== "nINSTREAM\n" || md5($data) !== $argv[1]) { fwrite($c, "bad request ERROR\n"); }'
            . 'elseif (isset($argv[2])) { fwrite($c, $argv[2] . "\n"); } else { sleep(4); }';
        $command = [PHP_BINARY, '-n', '-r', $code, '--', md5($contents)];
        if ($reply !== null) {
            $command[] = $reply;
        }

        $path = tempnam(sys_get_temp_dir(), 'scan');
        file_put_contents($path, $contents);
        $process = proc_open($command, [1 => ['pipe', 'w']], $pipes);
        $port = (int)substr(strrchr(trim(fgets($pipes[1])), ':'), 1);

        try {
            return (new ClamAvScanner(null, '127.0.0.1', $port, '', $timeout))->scan($path);
        } finally {
            fclose($pipes[1]);
            proc_terminate($process);
            proc_close($process);
            unlink($path);
        }
    }

    public function testStreamsFileContentsOverTcp(): void
    {
        $this->assertTrue($this->scanWithServerReply('stream: OK')->isClean());
        $this->assertTrue($this->scanWithServerReply('stream: OK', random_bytes(300000))->isClean());

        $infected = $this->scanWithServerReply('stream: Eicar-Test-Signature FOUND');
        $this->assertTrue($infected->isInfected());
        $this->assertSame('Eicar-Test-Signature', $infected->getVirusName());
    }

    public function testClamdErrorIsNotTreatedAsClean(): void
    {
        $result = $this->scanWithServerReply('INSTREAM size limit exceeded. ERROR');

        $this->assertTrue($result->hasError());
        $this->assertSame('INSTREAM size limit exceeded.', $result->getErrorMessage());
    }

    public function testUnresponsiveServerTimesOut(): void
    {
        $start = microtime(true);
        $result = $this->scanWithServerReply(null, 'hello', 1);

        $this->assertTrue($result->hasError());
        $this->assertLessThan(3.5, microtime(true) - $start);
    }

    public function testUnreachableTcpHostReturnsError(): void
    {
        $server = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int)substr(strrchr(stream_socket_get_name($server, false), ':'), 1);
        fclose($server);

        $this->assertTrue((new ClamAvScanner(null, '127.0.0.1', $port, '', 1))->scan(__FILE__)->hasError());
    }
}
