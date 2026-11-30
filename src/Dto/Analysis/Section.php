<?php

namespace App\Dto\Analysis;

final readonly class Section
{
    public function __construct(
        public string $title,
        public string $summary,
    ) {
    }
}
