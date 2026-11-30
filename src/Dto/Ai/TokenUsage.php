<?php

namespace App\Dto\Ai;

final readonly class TokenUsage
{
    public function __construct(
        public int $promptTokens = 0,
        public int $completionTokens = 0,
        public int $thoughtTokens = 0,
        public int $imageTokens = 0,
        public int $totalTokens = 0,
    ) {
    }
}
