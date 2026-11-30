<?php

namespace App\Dto\Writing;

final readonly class SkippedQuestion
{
    public function __construct(
        public string $planId,
        public string $reason,
    ) {
    }
}
