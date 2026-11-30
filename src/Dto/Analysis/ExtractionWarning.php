<?php

namespace App\Dto\Analysis;

final readonly class ExtractionWarning
{
    public function __construct(
        public int $page,
        public string $message,
    ) {
    }
}
