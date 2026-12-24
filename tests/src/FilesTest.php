<?php

namespace Uploady\Tests;

use CURLStringFile;
use PHPUnit\Framework\Attributes\DataProvider;
use Uploady\Tests\Support\Browser;
use Uploady\Tests\Support\Response;
use Uploady\Tests\Support\TestCase;

final class FilesTest extends TestCase
{
    private function editImage(Browser $browser, string $name, string $content, bool $withToken = true): Response
    {
        return $browser->post('actions/update_file.php?action=edit_image', [
            'csrf' => $withToken ? $browser->token() : '',
            'file' => new CURLStringFile($content, $name, 'image/png'),
        ]);
    }

    private function png(int $color = 0): string
    {
        $image = imagecreatetruecolor(4, 4);
        imagefill($image, 0, 0, $color);
        ob_start();
        imagepng($image);

        return ob_get_clean();
    }

    public function testUploadedFileCanBeDownloaded(): void
    {
        $response = $this->loggedInUser('bob')->upload('report.txt', 'the content');

        self::assertSame(200, $response->status);
        self::assertSame(200, $this->guest()->get("download.php?file_id={$response->json('file_id')}")->status);
        self::assertSame('the content', $this->guest()->get($response->json('directlink'))->body);
        self::assertSame(1, $this->countFiles('bob'));
    }

    #[DataProvider('forbiddenFiles')]
    public function testForbiddenFileIsRejected(string $name, string $content): void
    {
        $response = $this->loggedInUser('bob')->upload($name, $content);

        self::assertSame(400, $response->status);
        self::assertSame(0, $this->countFiles());
        self::assertSame([], $this->filesOnDisk('bob'));
    }

    public static function forbiddenFiles(): array
    {
        return [
            'PHP' => ['shell.php', '<?php echo 1;'],
            'PHP in upper case' => ['shell.PHP', '<?php echo 1;'],
            'PHP with a text name' => ['shell.txt', '<?php echo 1;'],
            'HTML' => ['page.html', '<!DOCTYPE html><script>alert(1)</script>'],
            'settings of the web server' => ['.htaccess', 'Options +Indexes'],
        ];
    }

    #[DataProvider('uploadUrls')]
    public function testGuestCanOnlyUploadIfPublicUploadIsOn(string $url): void
    {
        $file = fn() => ['file' => new CURLStringFile('content', 'file.txt', 'text/plain')];

        self::assertSame('login.php', $this->guest()->post($url, $file())->location);
        self::assertSame(0, $this->countFiles());

        $this->setting('public_upload', '1');
        self::assertSame(200, $this->guest()->post($url, $file())->status);
        self::assertSame(1, $this->countFiles());
    }

    public static function uploadUrls(): array
    {
        return [['actions/upload_file.php'], ['actions/upload_file.php/login.php'], ['actions/upload_file.php?login.php']];
    }

    public function testUploadIsBlockedIfTheVirusScannerDoesNotRun(): void
    {
        $bob = $this->loggedInUser('bob');
        $image = $bob->upload('photo.png', $this->png(), 'image/png');
        $this->setting('virus_scanner', '1');

        self::assertSame(400, $bob->upload()->status);
        self::assertSame(400, $this->editImage($bob, $image->json('filehash'), $this->png(255))->status);
        self::assertSame(1, $this->countFiles());
        self::assertSame($this->png(), $this->guest()->get($image->json('directlink'))->body);
        self::assertStringContainsString('ClamAV is not running', $this->admin()->get('admin/settings/view.php')->body);
    }

    public function testDeleteFromTheUploadPage(): void
    {
        $bob = $this->loggedInUser('bob');
        $id = $bob->upload()->json('file_id');

        self::assertSame(403, $bob->post('actions/delete_file.php', ['file_id' => $id])->status);
        self::assertCount(1, $this->filesOnDisk('bob'));

        self::assertSame(200, $bob->submit('actions/delete_file.php', ['file_id' => $id], 'index.php')->status);
        self::assertSame(0, $this->countFiles());
        self::assertSame([], $this->filesOnDisk('bob'));
    }

    public function testDeleteFromMyFiles(): void
    {
        $bob = $this->loggedInUser('bob');
        $id = $bob->upload('one.txt')->json('file_id');
        $bob->upload('two.txt');

        $bob->submit('profile/actions/delete.php', ['fileid' => [$id]], 'profile/my_files.php');

        self::assertSame(1, $this->countFiles());
        self::assertCount(1, $this->filesOnDisk('bob'));
    }

    public function testDeleteLinkAsksForConfirmation(): void
    {
        $bob = $this->loggedInUser('bob');
        $link = "delete.php?file_id={$bob->upload()->json('file_id')}&user_id=" . hash('sha256', 'bob');

        $bob->get($link);
        $bob->post($link);
        self::assertSame(1, $this->countFiles());

        $bob->submit($link, [], $link);
        self::assertSame(0, $this->countFiles());
        self::assertSame([], $this->filesOnDisk('bob'));
    }

    public function testUserCannotDeleteTheFilesOfSomeoneElse(): void
    {
        $id = $this->loggedInUser('bob')->upload()->json('file_id');
        $eve = $this->loggedInUser('eve');
        $owner = hash('sha256', 'bob');

        $eve->submit('actions/delete_file.php', ['file_id' => $id, 'user_id' => $owner], 'index.php');
        $eve->submit('profile/actions/delete.php', ['fileid' => [$id]], 'profile/my_files.php');
        $eve->submit("delete.php?file_id={$id}&user_id={$owner}", [], 'index.php');
        $eve->submit("delete.php?file_id={$id}&user_id=" . hash('sha256', 'eve'), [], 'index.php');

        self::assertSame(1, $this->countFiles('bob'));
        self::assertCount(1, $this->filesOnDisk('bob'));
    }

    public function testUserCannotEditTheFilesOfSomeoneElse(): void
    {
        $id = $this->loggedInUser('bob')->upload()->json('file_id');
        $eve = $this->loggedInUser('eve');

        self::assertSame(403, $eve->get("edit.php?file_id={$id}&user_id=" . hash('sha256', 'eve'))->status);

        $eve->submit('actions/update_file.php?action=delete_settings', ['file_id' => $id, 'days' => 1, 'downloads' => 1], 'index.php');
        self::assertSame(
            ['delete_at' => ['downloads' => 0, 'days' => 0]],
            json_decode($this->app->value('SELECT file_settings FROM files'), true)
        );
    }

    public function testFileIsDeletedAfterTheSelectedDays(): void
    {
        $bob = $this->loggedInUser('bob');
        $id = $bob->upload()->json('file_id');
        $edit = "edit.php?file_id={$id}&user_id=" . hash('sha256', 'bob');
        $bob->submit('actions/update_file.php?action=delete_settings', ['file_id' => $id, 'days' => 1, 'downloads' => 0], $edit);

        foreach ([23 => 1, 25 => 0] as $hours => $files) {
            $this->app->query('UPDATE files SET uploaded_at = ?', [gmdate('Y-m-d H:i:s', time() - $hours * 3600)]);
            $this->guest()->get("download.php?file_id={$id}");

            self::assertSame($files, $this->countFiles(), "after {$hours} hours");
            self::assertCount($files, $this->filesOnDisk('bob'));
        }
    }

    public function testFileIsDeletedAfterTheSelectedDownloads(): void
    {
        $bob = $this->loggedInUser('bob');
        $id = $bob->upload()->json('file_id');
        $bob->submit('actions/update_file.php?action=delete_settings', ['file_id' => $id, 'days' => 0, 'downloads' => 2], 'index.php');

        $this->guest()->get("download.php?file_id={$id}");
        $this->guest()->get("download.php?file_id={$id}");
        self::assertSame(1, $this->countFiles());

        $this->guest()->get("download.php?file_id={$id}");
        self::assertSame(0, $this->countFiles());
        self::assertSame([], $this->filesOnDisk('bob'));
    }

    public function testImageCanBeEdited(): void
    {
        $bob = $this->loggedInUser('bob');
        $image = $bob->upload('photo.png', $this->png(), 'image/png');
        $name = $image->json('filehash');

        self::assertSame(403, $this->editImage($bob, $name, $this->png(255), false)->status);
        self::assertSame($this->png(), $this->guest()->get($image->json('directlink'))->body);

        self::assertSame(200, $this->editImage($bob, $name, $this->png(255))->status);
        self::assertSame($this->png(255), $this->guest()->get($image->json('directlink'))->body);
    }

    public function testImageEditorCannotAddOrReplaceOtherFiles(): void
    {
        $name = $this->loggedInUser('bob')->upload('photo.png', $this->png(), 'image/png')->json('filehash');
        $eve = $this->loggedInUser('eve');
        $text = $eve->upload()->json('filehash');

        self::assertSame(400, $this->editImage($eve, 'new.png', $this->png())->status);
        self::assertSame(400, $this->editImage($eve, $text, $this->png())->status);
        self::assertSame(400, $this->editImage($eve, '../' . hash('sha256', 'bob') . "/{$name}", $this->png(255))->status);

        self::assertSame([$text], $this->filesOnDisk('eve'));
        self::assertSame($this->png(), file_get_contents($this->app->path('uploads/' . hash('sha256', 'bob') . "/{$name}")));
    }

    public function testNameOfAFileCannotInjectScripts(): void
    {
        $script = '"><script>alert(1)</script>';
        $bob = $this->loggedInUser('bob');
        $id = $bob->upload()->json('file_id');
        $data = json_decode($this->app->value('SELECT file_data FROM files'), true);
        $this->app->query('UPDATE files SET file_data = ?', [json_encode(array_fill_keys(
            ['filename', 'filehash', 'directlink', 'downloadlink', 'editlink', 'deletelink', 'qrcode'],
            $script
        ) + $data)]);

        $pages = [
            $this->guest()->get("download.php?file_id={$id}"),
            $bob->get('profile/my_files.php'),
            $bob->get("edit.php?file_id={$id}&user_id=" . hash('sha256', 'bob')),
            $this->admin()->get('admin/files/view.php'),
            $this->admin()->get('admin/index.php'),
        ];

        foreach ($pages as $page) {
            self::assertSame(200, $page->status);
            self::assertStringNotContainsString($script, $page->body);
        }
    }
}
