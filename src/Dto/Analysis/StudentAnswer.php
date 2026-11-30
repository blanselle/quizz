<?php

namespace App\Dto\Analysis;

final readonly class StudentAnswer
{
    public function __construct(
        public int $page,
        public string $text,
    ) {
    }
}
