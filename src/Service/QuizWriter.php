<?php

namespace App\Service;

use App\Dto\Ai\StructuredRequest;
use App\Dto\Analysis\LessonAnalysis;
use App\Dto\Plan\QuizPlan;
use App\Dto\Writing\WrittenQuiz;
use App\Dto\Writing\WrittenQuizReview;
use App\Entity\QuizGeneration;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Stage 3: writes one multiple-choice question per planned question (text only, no image involved).
 */
final readonly class QuizWriter
{
    private const STAGE = 'write';

    public function __construct(
        private StageRunner $runner,
        private PromptLibrary $prompts,
        private AiOutputMapper $mapper,
        private WrittenQuizReviewer $reviewer,
        #[Autowire('%env(AI_MODEL_WRITE)%')]
        private string $model,
    ) {
    }

    public function write(QuizGeneration $generation, LessonAnalysis $lesson, QuizPlan $plan): WrittenQuizReview
    {
        $grade = $generation->getGradeLevel();
        $flags = \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_PRETTY_PRINT;
        $request = new StructuredRequest(
            self::STAGE,
            $this->model,
            $this->prompts->system(self::STAGE, [], $grade),
            \sprintf("NIVEAU : %s (%s)\n\nANALYSE DU COURS :\n\n", $grade->label(), $grade->stage()->label()).json_encode($lesson->sourceDocument(), $flags)."\n\nPLAN DU QUIZ :\n\n".json_encode($plan->toWriterInput(), $flags),
            $this->prompts->schema(self::STAGE),
            null,
            0.3,
            8192,
        );

        return $this->runner->run(
            $generation,
            $request,
            $this->prompts->version(self::STAGE, $grade),
            fn (array $data, bool $isLastAttempt): WrittenQuizReview => $this->reviewer->review($this->mapper->map($data, WrittenQuiz::class), $plan, $grade->stage(), $isLastAttempt),
        );
    }
}
