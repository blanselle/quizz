<?php

namespace App\Dto\Ai;

/**
 * A prepared image, as the pipeline hands it to a provider.
 */
final readonly class ImageData
{
    public string $sha256;

    public function __construct(
        public string $mimeType,
        public string $content,
        public int $width,
        public int $height,
    ) {
        $this->sha256 = hash('sha256', $content);
    }

    public function size(): int
    {
        return \strlen($this->content);
    }
}
