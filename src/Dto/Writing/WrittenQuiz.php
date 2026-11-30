<?php

namespace App\Dto\Writing;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class WrittenQuiz
{
    /**
     * @param list<WrittenQuestion> $questions
     * @param list<SkippedQuestion> $skipped
     */
    public function __construct(
        #[Assert\Valid]
        public array $questions,
        public array $skipped,
    ) {
    }
}
