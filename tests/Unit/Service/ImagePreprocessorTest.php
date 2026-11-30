<?php

namespace App\Tests\Unit\Service;

use App\Exception\InvalidImageException;
use App\Service\ImagePreprocessor;
use PHPUnit\Framework\TestCase;

final class ImagePreprocessorTest extends TestCase
{
    private ImagePreprocessor $preprocessor;

    protected function setUp(): void
    {
        $this->preprocessor = new ImagePreprocessor();
    }

    private function encode(\GdImage $image, string $format): string
    {
        ob_start();
        match ($format) {
            'png' => imagepng($image),
            'webp' => imagewebp($image),
            default => imagejpeg($image),
        };

        return (string) ob_get_clean();
    }

    public function testDownscalesALargePhotoAndOutputsAJpeg(): void
    {
        $content = $this->encode(imagecreatetruecolor(4000, 3000), 'jpeg');

        $image = $this->preprocessor->prepare($content);

        $this->assertSame('image/jpeg', $image->mimeType);
        $this->assertSame(2048, $image->width);
        $this->assertSame(1536, $image->height);
        $this->assertSame([2048, 1536], \array_slice(getimagesizefromstring($image->content), 0, 2));
    }

    public function testKeepsASmallPhotoAtItsSize(): void
    {
        $image = $this->preprocessor->prepare($this->encode(imagecreatetruecolor(800, 600), 'jpeg'));

        $this->assertSame([800, 600], [$image->width, $image->height]);
    }

    public function testFlattensTransparencyOnWhite(): void
    {
        $png = imagecreatetruecolor(20, 20);
        imagealphablending($png, false);
        imagesavealpha($png, true);
        imagefill($png, 0, 0, (int) imagecolorallocatealpha($png, 0, 0, 0, 127));

        $image = $this->preprocessor->prepare($this->encode($png, 'png'));

        $decoded = imagecreatefromstring($image->content);
        $pixel = imagecolorat($decoded, 10, 10);
        $this->assertGreaterThan(240, ($pixel >> 16) & 0xFF, 'a transparent pixel must not turn black');
    }

    public function testAcceptsWebp(): void
    {
        $image = $this->preprocessor->prepare($this->encode(imagecreatetruecolor(50, 50), 'webp'));

        $this->assertSame('image/jpeg', $image->mimeType);
    }

    public function testRotatesAccordingToTheExifOrientation(): void
    {
        $source = imagecreatetruecolor(300, 100);
        $jpeg = $this->encode($source, 'jpeg');
        $jpeg = $this->withExifOrientation($jpeg, 6);

        $image = $this->preprocessor->prepare($jpeg);

        $this->assertSame([100, 300], [$image->width, $image->height], 'an orientation 6 photo is stored sideways and must be turned upright');
    }

    public function testDropsMetadata(): void
    {
        $jpeg = $this->withExifOrientation($this->encode(imagecreatetruecolor(100, 100), 'jpeg'), 1);

        $image = $this->preprocessor->prepare($jpeg);

        $this->assertStringNotContainsString('Exif', $image->content);
    }

    public function testComputesAHashOfTheOutput(): void
    {
        $image = $this->preprocessor->prepare($this->encode(imagecreatetruecolor(50, 50), 'jpeg'));

        $this->assertSame(hash('sha256', $image->content), $image->sha256);
        $this->assertSame(\strlen($image->content), $image->size());
    }

    public function testRejectsFilesThatAreNotImages(): void
    {
        $this->expectException(InvalidImageException::class);
        $this->preprocessor->prepare('%PDF-1.4 not an image');
    }

    public function testRejectsUnsupportedImageTypes(): void
    {
        $gif = imagecreatetruecolor(10, 10);
        ob_start();
        imagegif($gif);

        $this->expectException(InvalidImageException::class);
        $this->preprocessor->prepare((string) ob_get_clean());
    }

    public function testRejectsDecompressionBombs(): void
    {
        // A valid PNG header declaring 20000 x 20000 pixels
        $header = "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.pack('NNCCCCC', 20000, 20000, 8, 2, 0, 0, 0).pack('N', crc32('IHDR'.pack('NNCCCCC', 20000, 20000, 8, 2, 0, 0, 0)));

        $this->expectException(InvalidImageException::class);
        $this->expectExceptionMessage('too large');
        $this->preprocessor->prepare($header);
    }

    /**
     * Inserts an EXIF APP1 segment holding only the orientation tag right after the JPEG SOI marker.
     */
    private function withExifOrientation(string $jpeg, int $orientation): string
    {
        $tiff = "MM\x00\x2A\x00\x00\x00\x08".pack('n', 1).pack('nnNnn', 0x0112, 3, 1, $orientation, 0).pack('N', 0);
        $segment = "Exif\x00\x00".$tiff;

        return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', \strlen($segment) + 2).$segment.substr($jpeg, 2);
    }
}
