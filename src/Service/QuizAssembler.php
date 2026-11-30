<?php

namespace App\Service;

use App\Dto\Analysis\LessonAnalysis;
use App\Dto\Plan\QuizPlan;
use App\Dto\Writing\WrittenQuizReview;
use App\Entity\Quiz;
use App\Entity\QuizGeneration;
use App\Entity\User;
use Random\Randomizer;

/**
 * Builds the Quiz entity out of the reviewed stage results. The answers are shuffled here, in code:
 * models put the right answer in the same few positions.
 */
final readonly class QuizAssembler
{
    public function __construct(
        private Randomizer $randomizer = new Randomizer(),
    ) {
    }

    /**
     * @param list<array{code: string, message: string}> $warnings
     */
    public function assemble(User $owner, QuizGeneration $generation, LessonAnalysis $lesson, QuizPlan $plan, WrittenQuizReview $written, array $warnings): Quiz
    {
        $quiz = new Quiz(
            $owner,
            $generation,
            $generation->getGradeLevel(),
            '' !== trim($lesson->title) ? $lesson->title : 'Quiz',
            '' !== trim($lesson->subject) ? $lesson->subject : '',
            $warnings,
        );

        foreach ($written->questions as $item) {
            $planned = $plan->question($item->planId);
            $question = $quiz->addQuestion(
                $item->planId,
                $item->text,
                $item->explanation,
                $planned->evaluationType ?? 'recall',
                $planned->sourceIds ?? [],
                array_map(static fn ($e) => ['sourceId' => $e->sourceId, 'quote' => $e->quote], $planned->evidence ?? []),
            );

            $options = $this->randomizer->shuffleArray([
                ['text' => $item->correctAnswer, 'correct' => true],
                ...array_map(static fn (string $text) => ['text' => $text, 'correct' => false], $item->distractors),
            ]);
            foreach ($options as $option) {
                $question->addChoice($option['text'], $option['correct']);
            }
        }

        return $quiz;
    }
}
