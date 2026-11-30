<?php

namespace App\Dto\Ai;

final readonly class StructuredResponse
{
    /**
     * @param array<string, mixed> $data the JSON document produced by the model
     * @param array<string, mixed> $raw  the provider payload as received, kept for audit
     */
    public function __construct(
        public array $data,
        public array $raw,
        public string $provider,
        public string $model,
        public ?string $finishReason,
        public TokenUsage $usage,
    ) {
    }
}
