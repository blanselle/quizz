<?php

namespace App\Dto\Plan;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class QuizPlan
{
    /**
     * @param list<InventoryEntry>   $inventory
     * @param list<PlannedQuestion>  $questions
     * @param list<SkippedSource>    $skippedSources
     */
    public function __construct(
        #[Assert\Valid]
        public array $inventory,
        #[Assert\Valid]
        public array $questions,
        public array $skippedSources,
    ) {
    }

    /**
     * What the writer stage needs to know about each question to write.
     *
     * @return list<array<string, mixed>>
     */
    public function toWriterInput(): array
    {
        return array_map(static fn (PlannedQuestion $q) => [
            'planId' => $q->id,
            'theme' => $q->theme,
            'objective' => $q->objective,
            'evaluationType' => $q->evaluationType,
            'evidence' => array_map(static fn (Evidence $e) => ['sourceId' => $e->sourceId, 'quote' => $e->quote], $q->evidence),
        ], $this->questions);
    }

    public function question(string $id): ?PlannedQuestion
    {
        foreach ($this->questions as $question) {
            if ($question->id === $id) {
                return $question;
            }
        }

        return null;
    }
}
