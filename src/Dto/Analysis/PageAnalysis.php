<?php

namespace App\Dto\Analysis;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class PageAnalysis
{
    /**
     * @param list<string> $topics
     */
    public function __construct(
        public int $page,
        #[Assert\Choice(choices: ['lesson', 'exercise', 'evaluation', 'other'])]
        public string $kind,
        #[Assert\Choice(choices: ['good', 'partial', 'poor'])]
        public string $legibility,
        public array $topics,
    ) {
    }
}
