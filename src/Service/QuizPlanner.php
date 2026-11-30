<?php

namespace App\Service;

use App\Dto\Ai\StructuredRequest;
use App\Dto\Analysis\LessonAnalysis;
use App\Dto\Plan\PlanReview;
use App\Dto\Plan\QuizPlan;
use App\Entity\QuizGeneration;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Stage 2: decides what the quiz must evaluate (text only, no image involved).
 */
final readonly class QuizPlanner
{
    private const STAGE = 'plan';

    public function __construct(
        private StageRunner $runner,
        private PromptLibrary $prompts,
        private AiOutputMapper $mapper,
        private PlanReviewer $reviewer,
        #[Autowire('%env(AI_MODEL_PLAN)%')]
        private string $model,
        #[Autowire('%app.quiz.max_questions%')]
        private int $maxQuestions,
    ) {
    }

    public function plan(QuizGeneration $generation, LessonAnalysis $lesson): PlanReview
    {
        $grade = $generation->getGradeLevel();
        $request = new StructuredRequest(
            self::STAGE,
            $this->model,
            $this->prompts->system(self::STAGE, ['maxQuestions' => $this->maxQuestions], $grade),
            \sprintf("NIVEAU : %s (%s)\n\nANALYSE DU COURS :\n\n", $grade->label(), $grade->stage()->label()).json_encode($lesson->sourceDocument(), \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_PRETTY_PRINT),
            $this->prompts->schema(self::STAGE),
            null,
            0.2,
            8192,
        );

        return $this->runner->run(
            $generation,
            $request,
            $this->prompts->version(self::STAGE, $grade),
            fn (array $data): PlanReview => $this->reviewer->review($this->mapper->map($data, QuizPlan::class), $lesson, $this->maxQuestions),
        );
    }
}
