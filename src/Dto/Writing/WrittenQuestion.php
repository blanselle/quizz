<?php

namespace App\Dto\Writing;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class WrittenQuestion
{
    /**
     * @param list<string> $distractors
     */
    public function __construct(
        #[Assert\NotBlank]
        public string $planId,
        #[Assert\NotBlank]
        #[Assert\Length(max: 1000)]
        public string $text,
        #[Assert\NotBlank]
        #[Assert\Length(max: 500)]
        public string $correctAnswer,
        #[Assert\Count(exactly: 3)]
        #[Assert\All([new Assert\NotBlank(), new Assert\Length(max: 500)])]
        public array $distractors,
        #[Assert\NotBlank]
        #[Assert\Length(max: 1000)]
        public string $explanation,
    ) {
    }
}
