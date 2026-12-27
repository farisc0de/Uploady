<?php

namespace Farisc0de\PhpFileUploading\Tests\Unit;

use Farisc0de\PhpFileUploading\Events\EventDispatcher;
use Farisc0de\PhpFileUploading\Events\UploadEvents;
use Farisc0de\PhpFileUploading\File;
use Farisc0de\PhpFileUploading\Upload;
use Farisc0de\PhpFileUploading\UploadManager;
use Farisc0de\PhpFileUploading\Utility;

class UploadTest extends UploadTestCase
{
    private const MB = 1048576;
    private const PNG = "\x89PNG\r\n\x1a\n\0\0\0\rIHDR\0\0\0\x01\0\0\0\x01\x08\x02\0\0\0\x90wS\xde";
    private const ZIP = "PK\x03\x04\x14\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\x01\0\0\0a";
    private const SVG = '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>';

    private function upload(File $file): Upload
    {
        $upload = new Upload(new Utility());
        $upload->setUploadFolder(['folder_name' => 'storage', 'folder_path' => $this->dir . '/storage']);
        $upload->enableProtection();
        $upload->setUpload($file);

        return $upload;
    }

    public static function categoryLimits(): array
    {
        return [
            'image below 10 MB' => ['a.png', self::PNG, 9, true],
            'image above 10 MB' => ['a.png', self::PNG, 11, false],
            'archive above default' => ['a.zip', self::ZIP, 60, true],
            'document above 20 MB' => ['a.pdf', "%PDF-1.4\n", 21, false],
        ];
    }

    /**
     * @dataProvider categoryLimits
     */
    public function testCategorySizeLimits(string $name, string $header, int $megabytes, bool $allowed): void
    {
        $upload = $this->upload($this->makeFile($name, str_pad($header, $megabytes * self::MB, "\0")));

        $this->assertSame($allowed, $upload->checkSize());
        $this->assertSame($allowed, $upload->validate()->isValid());
    }

    public function testExplicitSizeLimitOverridesCategoryLimits(): void
    {
        $upload = $this->upload($this->makeFile('a.txt', str_repeat('a', 5000)));

        $upload->setSizeLimit('1 KB');
        $this->assertFalse($upload->checkSize());

        $upload->setSizeLimit('5 KB');
        $this->assertTrue($upload->checkSize());
    }

    public function testConstructorSizeOverridesCategoryLimits(): void
    {
        $upload = new Upload(new Utility(), $this->makeFile('a.txt', str_repeat('a', 5000)), [], '', '1 KB');
        $upload->enableProtection();

        $this->assertFalse($upload->checkSize());
    }

    public function testMissingFileIsReportedInsteadOfThrowing(): void
    {
        $upload = $this->upload($this->noFile());

        $this->assertFalse($upload->checkIfNotEmpty());
        $this->assertFalse($upload->upload());
        $this->assertSame('EMPTY_FILE', $upload->validate()->getErrors()[0]->getCode());
        $this->assertFalse((new Upload(new Utility(), $this->noFile()))->checkIfNotEmpty());
    }

    public function testNothingIsStoredWhenLinkConfigurationIsIncomplete(): void
    {
        $upload = $this->upload($this->makeFile('a.txt', 'hello'));
        $upload->setSiteUrl('https://example.com');

        $this->assertFalse($upload->upload());
        $this->assertSame([], $this->storedFiles());

        $upload->generateFileID();
        $upload->generateUserID(true);
        $this->assertTrue($upload->upload());
        $this->assertSame(['a.txt'], $this->storedFiles());
    }

    public function testFileIsRemovedWhenAfterUploadListenerThrows(): void
    {
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(UploadEvents::AFTER_UPLOAD, function () {
            throw new \RuntimeException('database is down');
        });
        $upload = $this->upload($this->makeFile('a.txt', 'hello'));
        $upload->setEventDispatcher($dispatcher);

        $this->assertFalse($upload->upload());
        $this->assertSame([], $this->storedFiles());
        $this->assertSame([], $upload->getFiles());
        $this->assertSame('database is down', $upload->getLogs()[0]['message']);
    }

    public function testFailedUploadKeepsExistingFile(): void
    {
        file_put_contents($this->dir . '/storage/a.txt', 'original');

        $this->assertFalse($this->upload($this->makeFile('a.txt', 'new'))->upload());
        $this->assertStringEqualsFile($this->dir . '/storage/a.txt', 'original');
    }

    public static function acceptedTypes(): array
    {
        return [
            'markdown' => ['a.md', "# Title\n\nText\n"],
            'rtf' => ['a.rtf', '{\rtf1\ansi hi}'],
            'wav' => ['a.wav', "RIFF\x24\0\0\0WAVEfmt \x10\0\0\0\x01\0\x01\0\x44\xac\0\0\x88\x58\x01\0\x02\0\x10\0data\0\0\0\0"],
            'rar' => ['a.rar', "Rar!\x1a\x07\x01\0" . '0123456789'],
            'ico' => ['a.ico', "\0\0\1\0\1\0\x10\x10\0\0\1\0\x20\0\x68\4\0\0\x16\0\0\0" . "\0\0\0\0\0\0\0\0"],
            'png' => ['a.png', self::PNG],
        ];
    }

    /**
     * @dataProvider acceptedTypes
     */
    public function testDefaultFilterAcceptsValidFiles(string $name, string $contents): void
    {
        $upload = $this->upload($this->makeFile($name, $contents));

        $this->assertTrue($upload->checkExtension());
        $this->assertTrue($upload->checkMime());
        $this->assertTrue($upload->validate()->isValid());
    }

    public static function rejectedTypes(): array
    {
        return [
            'svg' => ['a.svg', self::SVG],
            'xml' => ['a.xml', '<?xml version="1.0"?><html xmlns="http://www.w3.org/1999/xhtml"><script/></html>'],
            'svg as png' => ['a.png', self::SVG],
            'html as markdown' => ['a.md', '<html><script>alert(1)</script></html>'],
        ];
    }

    /**
     * @dataProvider rejectedTypes
     */
    public function testDefaultFilterRejectsScriptableFiles(string $name, string $contents): void
    {
        $upload = $this->upload($this->makeFile($name, $contents));

        $this->assertFalse($upload->checkMime());
        $this->assertFalse($upload->isImage());
        $this->assertFalse($upload->validate()->isValid());
    }

    public function testFileTypeCanBeAllowedExplicitly(): void
    {
        $upload = $this->upload($this->makeFile('a.svg', self::SVG));
        $upload->allowFileType('svg', 'image/svg+xml');

        $this->assertTrue($upload->checkExtension());
        $this->assertTrue($upload->checkMime());
    }

    public function testGeneratedUserIdDoesNotTouchApplicationSessionKey(): void
    {
        $_SESSION = [];
        $upload = new Upload(new Utility());
        $upload->generateUserID();

        $this->assertSame([UploadManager::SESSION_USER_ID_KEY => $upload->getUserID()], $_SESSION);

        $_SESSION['user_id'] = 42;
        $upload->generateUserID();
        $this->assertSame('42', $upload->getUserID());
        unset($_SESSION);
    }

    public function testQrCodeIsDisabledUntilServiceIsSet(): void
    {
        $upload = $this->upload($this->makeFile('a.txt', 'hello'));
        $upload->setSiteUrl('https://example.com');
        $upload->generateFileID();
        $upload->generateUserID(true);
        $this->assertArrayNotHasKey('qrcode', json_decode($upload->getJSON(), true));
        $this->assertTrue($upload->upload());

        $upload->setQrCodeService('https://quickchart.io/qr');
        $this->assertStringStartsWith('https://quickchart.io/qr?text=', json_decode($upload->getJSON(), true)['qrcode']);
    }

    public function testForbiddenNamesIgnoreCase(): void
    {
        $upload = $this->upload($this->makeFile('Shell.PHP', 'x'));

        $this->assertFalse($upload->checkForbidden());
        $this->assertContains('Filename is forbidden', $upload->validate()->getErrorMessages());

        $upload->setForbiddenFilter(['A & B.txt']);
        $this->assertTrue($upload->checkForbidden());

        $upload->setUpload($this->makeFile('a & b.txt', 'x'));
        $this->assertFalse($upload->checkForbidden());
    }

    public function testDirectLinkIsEncoded(): void
    {
        $upload = $this->upload($this->makeFile('my file & co.txt', 'x'));
        $upload->setSiteUrl('https://example.com');
        $upload->setUploadFolder(['folder_name' => 'my files/2026', 'folder_path' => $this->dir . '/storage']);

        $this->assertSame(
            'https://example.com/my%20files/2026/my%20file%20%26%20co.txt',
            $upload->generateDirectDownloadLink()
        );
    }

    public function testPathsAreUsedUnchanged(): void
    {
        $upload = new Upload(new Utility());
        $folder = $this->dir . '/a & b';
        $upload->createUploadFolder($folder);
        file_put_contents($folder . '/c & d.txt', 'x');

        $this->assertDirectoryExists($folder);
        $this->assertTrue($upload->isDir($folder));
        $this->assertTrue($upload->isFile($folder . '/c & d.txt'));
        $this->assertFalse($upload->isFile($folder));
    }
}
