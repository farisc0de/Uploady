<?php

namespace Farisc0de\PhpFileUploading\Tests\Unit;

use Farisc0de\PhpFileUploading\Image;

/**
 * @requires extension gd
 */
class ImageTest extends UploadTestCase
{
    private function image(string $type, int $width = 40, int $height = 40): string
    {
        $path = $this->dir . '/' . uniqid() . '.' . $type;
        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        ('image' . $type)($image, $path);

        return $path;
    }

    public function testGifOperations(): void
    {
        $image = new Image();
        $gif = $this->image('gif');
        $out = $this->dir . '/out.gif';

        $this->assertTrue($image->compress($gif, $out, 80));
        $this->assertTrue($image->resize($gif, $out, 10, 10));
        $this->assertTrue($image->applyFilter($gif, $out, IMG_FILTER_NEGATE));
        $this->assertTrue($image->addWatermark($gif, $this->image('png', 5, 5), $out));
        $this->assertSame('image/gif', getimagesize($out)['mime']);
    }

    public function testConvertGifToWebp(): void
    {
        $out = $this->dir . '/out.webp';

        $this->assertTrue((new Image())->convert($this->image('gif'), $out, 'webp'));
        $this->assertSame('image/webp', getimagesize($out)['mime']);
    }

    public function testConvertAcceptsJpg(): void
    {
        $out = $this->dir . '/out.jpg';

        $this->assertTrue((new Image())->convert($this->image('png'), $out, 'JPG'));
        $this->assertSame('image/jpeg', getimagesize($out)['mime']);
    }

    public function testWatermarkPositions(): void
    {
        foreach (['top-left', 'top-right', 'bottom-left', 'bottom-right', 'center'] as $position) {
            $this->assertTrue((new Image())->addWatermark(
                $this->image('png'),
                $this->image('png', 5, 5),
                $this->dir . '/out.png',
                $position
            ));
        }

        $this->expectException(\InvalidArgumentException::class);
        (new Image())->addWatermark($this->image('png'), $this->image('png', 5, 5), $this->dir . '/out.png', 'nowhere');
    }

    public function testResizeKeepsWebpTransparency(): void
    {
        $out = $this->dir . '/out.webp';
        (new Image())->resize($this->image('webp'), $out, 10, 10);

        $this->assertSame(127, (imagecolorat(imagecreatefromwebp($out), 5, 5) >> 24) & 127);
    }

    public function testResizeKeepsAtLeastOnePixel(): void
    {
        $out = $this->dir . '/out.png';
        (new Image())->resize($this->image('png', 3000, 1), $out, 100, 100);

        $this->assertSame([100, 1], array_slice(getimagesize($out), 0, 2));
    }

    public function testMemoryLimitIsNotLowered(): void
    {
        $image = $this->image('png');
        $original = ini_get('memory_limit');
        $warnings = [];
        ini_set('memory_limit', '1G');
        set_error_handler(function (int $level, string $message) use (&$warnings): bool {
            $warnings[] = $message;
            return true;
        });

        try {
            // PHP warns when the limit is set below current usage, which exposes any attempt to lower it
            $usage = str_repeat('x', 300 * 1024 * 1024);
            (new Image())->applyFilter($image, $this->dir . '/out.png', IMG_FILTER_NEGATE);
            unset($usage);

            $this->assertSame([], $warnings);
        } finally {
            restore_error_handler();
            ini_set('memory_limit', $original);
        }
    }
}
