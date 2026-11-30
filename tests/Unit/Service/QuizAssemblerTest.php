<?php

namespace App\Tests\Unit\Service;

use App\Dto\Analysis\LessonAnalysis;
use App\Dto\Plan\QuizPlan;
use App\Dto\Writing\WrittenQuiz;
use App\Dto\Writing\WrittenQuizReview;
use App\Entity\Choice;
use App\Entity\QuizGeneration;
use App\Entity\User;
use App\Enum\GradeLevel;
use App\Service\AiOutputMapper;
use App\Service\QuizAssembler;
use App\Tests\Support\Fixtures;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class QuizAssemblerTest extends KernelTestCase
{
    private function assemble(Randomizer $randomizer): \App\Entity\Quiz
    {
        $mapper = static::getContainer()->get(AiOutputMapper::class);
        $owner = new User();
        $lesson = $mapper->map(Fixtures::lesson(), LessonAnalysis::class);
        $plan = $mapper->map(Fixtures::plan(), QuizPlan::class);
        $written = $mapper->map(Fixtures::written(), WrittenQuiz::class);

        return (new QuizAssembler($randomizer))->assemble($owner, new QuizGeneration($owner, 'fake', GradeLevel::Cm2), $lesson, $plan, new WrittenQuizReview($written->questions, [], []), []);
    }

    public function testEveryQuestionHasItsFourChoicesAndExactlyOneIsCorrect(): void
    {
        $quiz = $this->assemble(new Randomizer(new Mt19937(1)));

        $this->assertCount(3, $quiz->getQuestions());
        foreach ($quiz->getQuestions() as $question) {
            $this->assertCount(4, $question->getChoices());
            $this->assertCount(1, $question->getChoices()->filter(static fn (Choice $c) => $c->isCorrect()));
        }
        $this->assertSame(['v1', 'c2'], $quiz->getQuestions()->last()->getSourceIds());
        $this->assertSame('dataInterpretation', $quiz->getQuestions()->last()->getEvaluationType());
        $this->assertSame(GradeLevel::Cm2, $quiz->getGradeLevel(), 'the quiz keeps the level of its generation');
    }

    public function testShufflingDoesNotAlwaysPutTheCorrectAnswerFirst(): void
    {
        $positions = [];
        foreach (range(1, 40) as $seed) {
            $quiz = $this->assemble(new Randomizer(new Mt19937($seed)));
            foreach ($quiz->getQuestions() as $question) {
                foreach ($question->getChoices() as $choice) {
                    if ($choice->isCorrect()) {
                        $positions[$choice->getPosition()] = true;
                    }
                }
            }
        }

        $this->assertSame([1, 2, 3, 4], array_keys(array_replace(array_flip([1, 2, 3, 4]), $positions)));
        $this->assertCount(4, $positions, 'the correct answer lands on every position');
    }

    public function testTheShuffleIsReproducibleWithTheSameSeed(): void
    {
        $order = static fn (\App\Entity\Quiz $q) => $q->getQuestions()->map(static fn ($question) => $question->getChoices()->map(static fn (Choice $c) => $c->getText())->toArray())->toArray();

        $this->assertSame($order($this->assemble(new Randomizer(new Mt19937(7)))), $order($this->assemble(new Randomizer(new Mt19937(7)))));
    }
}
