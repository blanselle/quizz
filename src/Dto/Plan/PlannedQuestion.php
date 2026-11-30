<?php

namespace App\Dto\Plan;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class PlannedQuestion
{
    /**
     * @param list<string>   $sourceIds
     * @param list<Evidence> $evidence
     */
    public function __construct(
        #[Assert\Regex('/^q\d+$/')]
        public string $id,
        #[Assert\Choice(choices: ['core', 'extension'])]
        public string $priority,
        #[Assert\NotBlank]
        #[Assert\Length(max: 255)]
        public string $theme,
        #[Assert\NotBlank]
        #[Assert\Length(max: 1000)]
        public string $objective,
        #[Assert\Choice(choices: ['recall', 'understanding', 'comparison', 'dataInterpretation', 'application'])]
        public string $evaluationType,
        #[Assert\Count(min: 1)]
        public array $sourceIds,
        #[Assert\Valid]
        public array $evidence,
    ) {
    }
}
