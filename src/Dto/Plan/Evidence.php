<?php

namespace App\Dto\Plan;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class Evidence
{
    public function __construct(
        #[Assert\NotBlank]
        public string $sourceId,
        #[Assert\NotBlank]
        #[Assert\Length(max: 1000)]
        public string $quote,
    ) {
    }
}
