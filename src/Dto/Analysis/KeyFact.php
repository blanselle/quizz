<?php

namespace App\Dto\Analysis;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class KeyFact
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 1000)]
        public string $text,
        public bool $highlighted,
    ) {
    }
}
