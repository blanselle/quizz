<?php

namespace App\Dto\Ai;

final readonly class ImageBatch
{
    /**
     * @param list<ProviderImage> $images
     */
    public function __construct(
        public string $provider,
        public array $images,
    ) {
    }
}
