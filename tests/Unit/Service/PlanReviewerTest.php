<?php

namespace App\Tests\Unit\Service;

use App\Dto\Analysis\LessonAnalysis;
use App\Dto\Plan\QuizPlan;
use App\Exception\AiInvalidOutputException;
use App\Service\AiOutputMapper;
use App\Service\PlanReviewer;
use App\Tests\Support\Fixtures;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class PlanReviewerTest extends KernelTestCase
{
    private AiOutputMapper $mapper;
    private PlanReviewer $reviewer;
    private LessonAnalysis $lesson;

    protected function setUp(): void
    {
        $this->mapper = static::getContainer()->get(AiOutputMapper::class);
        $this->reviewer = static::getContainer()->get(PlanReviewer::class);
        $this->lesson = $this->mapper->map(Fixtures::lesson(), LessonAnalysis::class);
    }

    /**
     * @param array<string, mixed> $plan
     */
    private function plan(array $plan): QuizPlan
    {
        return $this->mapper->map($plan, QuizPlan::class);
    }

    public function testKeepsAValidPlanUntouched(): void
    {
        $review = $this->reviewer->review($this->plan(Fixtures::plan()), $this->lesson, 15);

        $this->assertCount(3, $review->plan->questions);
        $this->assertSame([], $review->notes);
        $this->assertSame([], $review->warnings);
    }

    public function testDropsEvidenceThatIsNotInTheLesson(): void
    {
        $data = Fixtures::plan();
        $data['questions'][2]['evidence'][] = ['sourceId' => 'v1', 'quote' => 'Août : 30 °C et 2 mm'];

        $review = $this->reviewer->review($this->plan($data), $this->lesson, 15);

        $this->assertCount(1, $review->plan->questions[2]->evidence);
        $this->assertStringContainsString('introuvable', $review->notes[0]);
    }

    public function testDropsAQuestionWhoseEvidenceIsInvented(): void
    {
        $data = Fixtures::plan();
        $data['questions'][0]['evidence'] = [['sourceId' => 'c1', 'quote' => 'Une phrase que le cours ne contient pas']];

        $review = $this->reviewer->review($this->plan($data), $this->lesson, 15);

        $this->assertSame(['q2', 'q3'], array_map(static fn ($q) => $q->id, $review->plan->questions));
        $this->assertStringContainsString('q1 retirée', implode(' ', $review->notes));
    }

    public function testDropsAQuestionWithoutAKnownSource(): void
    {
        $data = Fixtures::plan();
        $data['questions'][1]['sourceIds'] = ['c99'];

        $review = $this->reviewer->review($this->plan($data), $this->lesson, 15);

        $this->assertSame(['q1', 'q3'], array_map(static fn ($q) => $q->id, $review->plan->questions));
    }

    public function testIgnoresUnknownSourcesButKeepsTheKnownOnes(): void
    {
        $data = Fixtures::plan();
        $data['questions'][2]['sourceIds'] = ['v1', 'v42'];

        $review = $this->reviewer->review($this->plan($data), $this->lesson, 15);

        $this->assertSame(['v1'], $review->plan->questions[2]->sourceIds);
    }

    public function testCapsTheNumberOfQuestionsKeepingCoreOnesFirst(): void
    {
        $review = $this->reviewer->review($this->plan(Fixtures::plan()), $this->lesson, 2);

        $this->assertSame(['q1', 'q2'], array_map(static fn ($q) => $q->id, $review->plan->questions));
        $this->assertStringContainsString('q3 retirée', implode(' ', $review->notes));
    }

    public function testCapKeepsThePedagogicalOrder(): void
    {
        $data = Fixtures::plan();
        $data['questions'][0]['priority'] = 'extension';

        $review = $this->reviewer->review($this->plan($data), $this->lesson, 2);

        $this->assertSame(['q1', 'q2'], array_map(static fn ($q) => $q->id, $review->plan->questions), 'core q2 first, then the first extension, and the plan order is restored');
    }

    public function testRejectsDuplicatedQuestionIds(): void
    {
        $data = Fixtures::plan();
        $data['questions'][1]['id'] = 'q1';

        $this->expectException(AiInvalidOutputException::class);
        $this->reviewer->review($this->plan($data), $this->lesson, 15);
    }

    public function testRejectsAPlanWithNoUsableQuestion(): void
    {
        $data = Fixtures::plan();
        $data['questions'] = [$data['questions'][0]];
        $data['questions'][0]['sourceIds'] = ['nope'];

        $this->expectException(AiInvalidOutputException::class);
        $this->reviewer->review($this->plan($data), $this->lesson, 15);
    }

    public function testWarnsAboutEssentialConceptsNobodyCovers(): void
    {
        $data = Fixtures::plan();
        unset($data['questions'][1]);
        $data['questions'] = array_values($data['questions']);
        $data['questions'][1]['sourceIds'] = ['v1'];

        $review = $this->reviewer->review($this->plan($data), $this->lesson, 15);

        $this->assertSame(['La notion « Climat méditerranéen » n\'est évaluée par aucune question.'], $review->warnings);
    }

    public function testReportsTheSourcesTheModelSkipped(): void
    {
        $data = Fixtures::plan();
        $data['skippedSources'] = [['sourceId' => 'v1', 'reason' => 'Données absentes.']];

        $review = $this->reviewer->review($this->plan($data), $this->lesson, 15);

        $this->assertSame(['« Diagramme ombrothermique de Marseille » n\'a pas pu servir de base à une question : Données absentes.'], $review->warnings);
    }
}
