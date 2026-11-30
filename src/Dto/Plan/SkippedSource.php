<?php

namespace App\Dto\Plan;

final readonly class SkippedSource
{
    public function __construct(
        public string $sourceId,
        public string $reason,
    ) {
    }
}
