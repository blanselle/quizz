<?php

namespace App\Tests\Unit\Service;

use App\Dto\Analysis\LessonAnalysis;
use App\Dto\Plan\QuizPlan;
use App\Dto\Writing\WrittenQuiz;
use App\Exception\AiInvalidOutputException;
use App\Service\AiOutputMapper;
use App\Tests\Support\Fixtures;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class AiOutputMapperTest extends KernelTestCase
{
    private AiOutputMapper $mapper;

    protected function setUp(): void
    {
        $this->mapper = static::getContainer()->get(AiOutputMapper::class);
    }

    public function testMapsALessonAnalysisWithNestedObjects(): void
    {
        $lesson = $this->mapper->map(Fixtures::lesson(), LessonAnalysis::class);

        $this->assertTrue($lesson->containsLessonContent);
        $this->assertCount(2, $lesson->concepts);
        $this->assertSame('c1', $lesson->concepts[0]->id);
        $this->assertTrue($lesson->concepts[0]->keyFacts[0]->highlighted);
        $this->assertSame(['Juillet', '23', '11'], $lesson->visualDocuments[0]->table->rows[0]->cells);
        $this->assertSame('méditerranéen', $lesson->studentAnswers[0]->text);
    }

    public function testStudentAnswersNeverReachTheNextStages(): void
    {
        $lesson = $this->mapper->map(Fixtures::lesson(), LessonAnalysis::class);

        $this->assertStringNotContainsString('studentAnswers', json_encode($lesson->sourceDocument()));
        $this->assertSame(['title', 'subject', 'summary', 'sections', 'concepts', 'visualDocuments'], array_keys($lesson->sourceDocument()));
    }

    public function testMapsAPlanAndAWrittenQuiz(): void
    {
        $plan = $this->mapper->map(Fixtures::plan(), QuizPlan::class);
        $written = $this->mapper->map(Fixtures::written(), WrittenQuiz::class);

        $this->assertCount(3, $plan->questions);
        $this->assertSame('v1', $plan->questions[2]->evidence[0]->sourceId);
        $this->assertCount(3, $written->questions[0]->distractors);
    }

    public function testReportsAWrongStructure(): void
    {
        $data = Fixtures::lesson();
        unset($data['title']);
        $data['concepts'][0]['importance'] = 'whatever';

        try {
            $this->mapper->map($data, LessonAnalysis::class);
            $this->fail('An exception was expected.');
        } catch (AiInvalidOutputException $e) {
            $this->assertNotEmpty($e->errors);
        }
    }

    public function testRejectsAnInvalidEnumValue(): void
    {
        $data = Fixtures::plan();
        $data['questions'][0]['evaluationType'] = 'guessing';

        $this->expectException(AiInvalidOutputException::class);
        $this->mapper->map($data, QuizPlan::class);
    }

    public function testRejectsAWrongNumberOfDistractors(): void
    {
        $data = Fixtures::written();
        $data['questions'][0]['distractors'] = ['Une seule'];

        $this->expectException(AiInvalidOutputException::class);
        $this->mapper->map($data, WrittenQuiz::class);
    }
}
