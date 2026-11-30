<?php

namespace App\Dto\Ai;

/**
 * An image as a provider holds it: either a remote file (uri + remoteName)
 * or raw content for providers that take images inline.
 */
final readonly class ProviderImage
{
    public function __construct(
        public string $label,
        public string $mimeType,
        public int $sizeBytes,
        public string $sha256,
        public ?string $uri = null,
        public ?string $remoteName = null,
        public ?\DateTimeImmutable $expiresAt = null,
        public ?string $content = null,
    ) {
    }
}
