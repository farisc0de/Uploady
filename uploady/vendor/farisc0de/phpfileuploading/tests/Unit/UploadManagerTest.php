<?php

namespace Farisc0de\PhpFileUploading\Tests\Unit;

use Farisc0de\PhpFileUploading\Exception\StorageException;
use Farisc0de\PhpFileUploading\RateLimiting\InMemoryRateLimiter;
use Farisc0de\PhpFileUploading\Events\UploadEvents;
use Farisc0de\PhpFileUploading\Exception\ValidationException;
use Farisc0de\PhpFileUploading\Security\ScanResult;
use Farisc0de\PhpFileUploading\Security\VirusScannerInterface;
use Farisc0de\PhpFileUploading\Storage\LocalStorage;
use Farisc0de\PhpFileUploading\UploadManager;
use Farisc0de\PhpFileUploading\Validation\ValidationChain;
use Farisc0de\PhpFileUploading\Validation\Validators\FilenameValidator;
use Farisc0de\PhpFileUploading\Validation\Validators\MimeTypeValidator;

class UploadManagerTest extends UploadTestCase
{
    private function manager(?VirusScannerInterface $scanner = null, ?ValidationChain $validator = null): UploadManager
    {
        $storage = new LocalStorage($this->dir . '/storage', 0755, 0644, 'https://example.com/files');

        return new UploadManager($storage, $validator, null, $scanner);
    }

    private function failingScanner(): VirusScannerInterface
    {
        $scanner = $this->createStub(VirusScannerInterface::class);
        $scanner->method('scan')->willReturn(ScanResult::error('file', 'clamd is down'));

        return $scanner;
    }

    public function testUploadStoresFile(): void
    {
        $result = $this->manager()->upload($this->makeFile('a.txt', 'hello'));

        $this->assertTrue($result->isSuccess());
        $this->assertSame([$result->getStoredFilename()], $this->storedFiles());
    }

    public function testEmptyFileIsReportedAsEmpty(): void
    {
        $validator = (new ValidationChain())->addValidator(new MimeTypeValidator(['text/plain']));

        foreach ([$this->makeFile('a.txt', ''), $this->noFile()] as $file) {
            $result = $this->manager(null, $validator)->upload($file);

            $this->assertFalse($result->isSuccess());
            $this->assertSame(ValidationException::CODE_EMPTY_FILE, $result->getErrorCode());
        }
    }

    public function testUploadIsRejectedWhenScanFails(): void
    {
        $result = $this->manager($this->failingScanner())->upload($this->makeFile('a.txt', 'hello'));

        $this->assertFalse($result->isSuccess());
        $this->assertSame(ValidationException::CODE_SCAN_FAILED, $result->getErrorCode());
        $this->assertTrue($result->getScanResult()->hasError());
        $this->assertSame([], $this->storedFiles());
    }

    public function testScanErrorsCanBeAllowed(): void
    {
        $manager = $this->manager($this->failingScanner())->setAllowUploadOnScanError(true);

        $this->assertTrue($manager->upload($this->makeFile('a.txt', 'hello'))->isSuccess());
    }

    public function testFileIsRemovedWhenAfterUploadListenerThrows(): void
    {
        $manager = $this->manager()->setSiteUrl('https://example.com')->setFileId('f1')->setUserId('u1');
        $manager->getEventDispatcher()->addListener(UploadEvents::AFTER_UPLOAD, function () {
            throw new \RuntimeException('database is down');
        });

        $result = $manager->upload($this->makeFile('a.txt', 'hello'));

        $this->assertFalse($result->isSuccess());
        $this->assertSame('database is down', $result->getError());
        $this->assertNull($result->getStoredPath());
        $this->assertNull($result->getPublicUrl());
        $this->assertSame([], $result->getLinks());
        $this->assertSame([], $this->storedFiles());
    }

    public function testFileIsRemovedWhenAfterUploadListenerRaisesError(): void
    {
        $manager = $this->manager();
        $manager->getEventDispatcher()->addListener(UploadEvents::AFTER_UPLOAD, function () {
            throw new \TypeError('bug in listener');
        });

        try {
            $manager->upload($this->makeFile('a.txt', 'hello'));
            $this->fail('Expected the error to propagate');
        } catch (\TypeError) {
            $this->assertSame([], $this->storedFiles());
        }
    }

    public function testSafeArrayEscapesFilenameEverywhere(): void
    {
        $validator = (new ValidationChain())->addValidator(new FilenameValidator(['<img src=x>.jpg']));
        $result = $this->manager(null, $validator)->upload($this->makeFile('<img src=x>.jpg', 'x'));

        $this->assertStringContainsString('<img', $result->toJson());
        $this->assertStringNotContainsString('<img', json_encode($result->toArraySafe()));
        $this->assertSame('&lt;img src=x&gt;.jpg', $result->toArraySafe()['original_filename']);
    }

    public function testSafeArrayKeepsUrlsUsable(): void
    {
        $result = $this->manager()->setSiteUrl('https://example.com')->setFileId('f1')->setUserId('u1')
            ->upload($this->makeFile('a.txt', 'x'))
            ->setPublicUrl('https://example.com/<b>.txt');
        $safe = $result->toArraySafe();

        $this->assertSame('https://example.com/delete.php?file_id=f1&user_id=u1', $safe['links']['delete']);
        $this->assertSame('https://example.com/%3Cb%3E.txt', $safe['public_url']);
    }

    public function testGeneratedUserIdDoesNotTouchApplicationSessionKey(): void
    {
        // Sessions cannot start once PHPUnit has printed output, so use a separate process
        $code = 'require $argv[1]; ini_set("session.save_path", $argv[2]);'
            . '$m = Farisc0de\PhpFileUploading\UploadManager::class;'
            . '$first = $m::createUserId(); $session = $_SESSION; $second = $m::createUserId();'
            . '$_SESSION["user_id"] = 42; echo json_encode([$first, $second, $session, $m::createUserId()]);';
        $command = [PHP_BINARY, '-n', '-r', $code, '--', dirname(__DIR__, 2) . '/vendor/autoload.php', $this->dir];
        $process = proc_open($command, [1 => ['pipe', 'w']], $pipes);
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        proc_close($process);

        [$first, $second, $session, $withApplicationId] = json_decode($output, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame([UploadManager::SESSION_USER_ID_KEY => $first], $session);
        $this->assertSame($first, $second);
        $this->assertSame('42', $withApplicationId);
    }

    public function testExistingFileIsNotOverwrittenByDefault(): void
    {
        $manager = $this->manager()->setHashFilenames(false);
        $this->assertTrue($manager->upload($this->makeFile('a.txt', 'first'))->isSuccess());

        $result = $manager->upload($this->makeFile('a.txt', 'second'));
        $this->assertFalse($result->isSuccess());
        $this->assertSame(StorageException::CODE_FILE_EXISTS, $result->getErrorCode());
        $this->assertStringEqualsFile($this->dir . '/storage/a.txt', 'first');

        $manager->setOverwriteExisting(true);
        $this->assertTrue($manager->upload($this->makeFile('a.txt', 'second'))->isSuccess());
        $this->assertStringEqualsFile($this->dir . '/storage/a.txt', 'second');
    }

    public function testRateLimitedResultHasRetryAfterHeader(): void
    {
        $manager = $this->manager()->setRateLimiter(new InMemoryRateLimiter(1, 60));
        $first = $manager->upload($this->makeFile('a.txt', 'x'), '', 'ip');
        $second = $manager->upload($this->makeFile('a.txt', 'x'), '', 'ip');

        $this->assertArrayNotHasKey('Retry-After', $first->getRateLimitHeaders());
        $this->assertSame(ValidationException::CODE_RATE_LIMIT_EXCEEDED, $second->getErrorCode());
        $this->assertGreaterThan(0, $second->getRateLimitHeaders()['Retry-After']);
        $this->assertSame(0, $second->getRateLimitHeaders()['X-RateLimit-Remaining']);
    }

    public function testQrCodesAreDisabledUntilServiceIsSet(): void
    {
        $manager = $this->manager()->setSiteUrl('https://example.com')->setFileId('f1');
        $link = urlencode('https://example.com/download.php?file_id=f1');

        $default = $manager->upload($this->makeFile('a.txt', 'x'))->getLinks();
        $this->assertArrayNotHasKey('qrcode', $default);
        $this->assertArrayHasKey('download', $default);

        $manager->setQrCodeService('/qr.php');
        $custom = $manager->upload($this->makeFile('a.txt', 'x'))->getLinks();
        $this->assertSame("/qr.php?text={$link}&size=150", $custom['qrcode']);

        $manager->setQrCodeService(null);
        $this->assertArrayNotHasKey('qrcode', $manager->upload($this->makeFile('a.txt', 'x'))->getLinks());
    }

    public function testLinksAreEncoded(): void
    {
        $result = $this->manager()->setHashFilenames(false)->setSiteUrl('https://example.com')
            ->upload($this->makeFile('my file.txt', 'x'), 'my files/2026');

        $this->assertSame('https://example.com/my%20files/2026/my%20file.txt', $result->getDirectLink());
        $this->assertSame('https://example.com/files/my%20files/2026/my%20file.txt', $result->getPublicUrl());
        $this->assertSame('my files/2026/my file.txt', $result->getStoredPath());
    }
}
