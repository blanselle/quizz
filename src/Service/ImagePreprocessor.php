<?php

namespace App\Service;

use App\Dto\Ai\ImageData;
use App\Exception\InvalidImageException;

/**
 * Turns an uploaded photo into what the AI provider receives: upright, reasonably sized, metadata-free JPEG.
 * Re-encoding drops EXIF data (GPS position, device...), which a photo of a child's notebook has no reason to leak.
 */
final class ImagePreprocessor
{
    private const MAX_SIDE = 2048;
    private const MAX_PIXELS = 60_000_000;
    private const JPEG_QUALITY = 85;
    private const ACCEPTED_TYPES = [\IMAGETYPE_JPEG, \IMAGETYPE_PNG, \IMAGETYPE_WEBP];

    public function prepare(string $content): ImageData
    {
        $info = @getimagesizefromstring($content);
        if (false === $info || !\in_array($info[2], self::ACCEPTED_TYPES, true)) {
            throw new InvalidImageException('Only JPEG, PNG and WebP photos are accepted.');
        }
        if ($info[0] * $info[1] > self::MAX_PIXELS) {
            throw new InvalidImageException('A photo is too large (more than 60 megapixels).');
        }

        $image = @imagecreatefromstring($content);
        if (false === $image) {
            throw new InvalidImageException('A photo could not be read.');
        }

        if (\IMAGETYPE_JPEG === $info[2]) {
            $image = $this->rotate($image, $this->exifOrientation($content));
        }

        $image = $this->flatten($image);
        $image = $this->downscale($image);

        ob_start();
        imagejpeg($image, null, self::JPEG_QUALITY);
        $jpeg = (string) ob_get_clean();
        $width = imagesx($image);
        $height = imagesy($image);

        return new ImageData('image/jpeg', $jpeg, $width, $height);
    }

    private function exifOrientation(string $content): int
    {
        $stream = fopen('php://memory', 'r+');
        if (false === $stream) {
            return 1;
        }
        fwrite($stream, $content);
        rewind($stream);
        $exif = @exif_read_data($stream);
        fclose($stream);

        return \is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
    }

    private function rotate(\GdImage $image, int $orientation): \GdImage
    {
        $angle = match ($orientation) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        return 0 === $angle ? $image : (imagerotate($image, $angle, 0) ?: $image);
    }

    /**
     * Draws the image on a white background, so that transparent PNGs do not turn black as JPEG.
     */
    private function flatten(\GdImage $image): \GdImage
    {
        $flat = imagecreatetruecolor(imagesx($image), imagesy($image));
        imagefill($flat, 0, 0, (int) imagecolorallocate($flat, 255, 255, 255));
        imagecopy($flat, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));

        return $flat;
    }

    private function downscale(\GdImage $image): \GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $longest = max($width, $height);
        if ($longest <= self::MAX_SIDE) {
            return $image;
        }

        $ratio = self::MAX_SIDE / $longest;

        return imagescale($image, max(1, (int) round($width * $ratio)), max(1, (int) round($height * $ratio)), \IMG_BICUBIC) ?: $image;
    }
}
