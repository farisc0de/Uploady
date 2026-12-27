<?php

namespace Farisc0de\PhpFileUploading\Tests\Unit\RateLimiting;

use Farisc0de\PhpFileUploading\RateLimiting\FileRateLimiter;
use PHPUnit\Framework\TestCase;

class FileRateLimiterTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/phpfileuploading_rl_' . uniqid();
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*'));
        rmdir($this->dir);
    }

    public function testCheckEnforcesLimitPerIdentifier(): void
    {
        $limiter = new FileRateLimiter($this->dir, 2, 60);

        $this->assertSame(1, $limiter->check('a')->getRemaining());
        $this->assertTrue($limiter->check('a')->isAllowed());

        $blocked = (new FileRateLimiter($this->dir, 2, 60))->check('a');
        $this->assertFalse($blocked->isAllowed());
        $this->assertGreaterThan(0, $blocked->getRetryAfter());
        $this->assertTrue($limiter->check('b')->isAllowed());

        $limiter->reset('a');
        $this->assertSame(2, $limiter->getRemainingAttempts('a'));
    }

    public function testExpiredHitsAreIgnored(): void
    {
        $limiter = new FileRateLimiter($this->dir, 1, 60);
        $limiter->check('a');
        file_put_contents(glob($this->dir . '/*')[0], json_encode(['hits' => [time() - 61]]));

        $this->assertTrue($limiter->check('a')->isAllowed());
    }

    public function testConcurrentChecksCannotExceedLimit(): void
    {
        new FileRateLimiter($this->dir, 5, 600);
        $code = 'require $argv[1]; $l = new Farisc0de\PhpFileUploading\RateLimiting\FileRateLimiter($argv[2], 5, 600);'
            . 'echo "ready\n"; fgets(STDIN); $n = 0;'
            . 'for ($i = 0; $i < 10; $i++) { $n += (int)$l->check("ip")->isAllowed(); } echo $n, "\n";';

        $workers = [];
        for ($i = 0; $i < 8; $i++) {
            $command = [PHP_BINARY, '-n', '-r', $code, '--', dirname(__DIR__, 3) . '/vendor/autoload.php', $this->dir];
            $process = proc_open($command, [['pipe', 'r'], ['pipe', 'w']], $pipes);
            $workers[] = [$process, $pipes];
        }

        foreach ($workers as [, $pipes]) {
            $this->assertSame('ready', trim(fgets($pipes[1])));
        }
        foreach ($workers as [, $pipes]) {
            fwrite($pipes[0], "go\n");
        }

        $allowed = 0;
        foreach ($workers as [$process, $pipes]) {
            $allowed += (int)fgets($pipes[1]);
            array_map('fclose', $pipes);
            proc_close($process);
        }

        $this->assertSame(5, $allowed);
    }
}
