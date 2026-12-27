<?php

namespace Farisc0de\PhpFileUploading\Tests\Unit\Logging;

use Farisc0de\PhpFileUploading\Logging\LogLevel;
use Farisc0de\PhpFileUploading\Logging\PsrLoggerAdapter;
use Farisc0de\PhpFileUploading\Upload;
use Farisc0de\PhpFileUploading\Utility;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;

class PsrLoggerAdapterTest extends TestCase
{
    public function testForwardsEveryLevelToPsrLogger(): void
    {
        $psr = new class extends AbstractLogger {
            public array $records = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->records[] = [$level, $message, $context];
            }
        };
        $adapter = new PsrLoggerAdapter($psr);

        foreach (LogLevel::all() as $level) {
            $adapter->$level('hi {n}', ['n' => 1]);
            $adapter->log($level, 'hi {n}', ['n' => 1]);
        }

        $expected = [];
        foreach (LogLevel::all() as $level) {
            array_push($expected, [$level, 'hi {n}', ['n' => 1]], [$level, 'hi {n}', ['n' => 1]]);
        }
        $this->assertSame($expected, $psr->records);

        $upload = new Upload(new Utility());
        $upload->setLogger($adapter);
        $upload->enableProtection();
        $this->assertCount(count($expected) + 1, $psr->records);
    }
}
