<?php

namespace App\Tests\Unit\Service;

use App\Dto\Plan\QuizPlan;
use App\Dto\Writing\WrittenQuiz;
use App\Dto\Writing\WrittenQuizReview;
use App\Enum\SchoolStage;
use App\Exception\AiInvalidOutputException;
use App\Service\AiOutputMapper;
use App\Service\WrittenQuizReviewer;
use App\Tests\Support\Fixtures;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class WrittenQuizReviewerTest extends KernelTestCase
{
    private AiOutputMapper $mapper;
    private WrittenQuizReviewer $reviewer;
    private QuizPlan $plan;

    protected function setUp(): void
    {
        $this->mapper = static::getContainer()->get(AiOutputMapper::class);
        $this->reviewer = static::getContainer()->get(WrittenQuizReviewer::class);
        $this->plan = $this->mapper->map(Fixtures::plan(), QuizPlan::class);
    }

    /**
     * @param array<string, mixed> $written
     */
    private function review(array $written, bool $isLastAttempt = false, SchoolStage $stage = SchoolStage::Primary): WrittenQuizReview
    {
        return $this->reviewer->review($this->mapper->map($written, WrittenQuiz::class), $this->plan, $stage, $isLastAttempt);
    }

    public function testAcceptsAValidQuiz(): void
    {
        $review = $this->review(Fixtures::written());

        $this->assertCount(3, $review->questions);
        $this->assertSame([], $review->notes);
        $this->assertSame([], $review->warnings);
    }

    public function testKeepsThePlanOrderWhateverTheModelReturned(): void
    {
        $data = Fixtures::written();
        $data['questions'] = array_reverse($data['questions']);

        $review = $this->review($data);

        $this->assertSame(['q1', 'q2', 'q3'], array_map(static fn ($q) => $q->planId, $review->questions));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function supportReferences(): iterable
    {
        yield 'document' => ['D\'après le document, quel climat est représenté ?'];
        yield 'carte' => ['Sur la carte, où se situe le climat polaire ?'];
        yield 'tableau' => ['Dans le tableau, quelle ville est la plus chaude ?'];
        yield 'above' => ['Observe le schéma ci-dessus et réponds.'];
        yield 'regarde' => ['Regarde bien : quel climat est-ce ?'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('supportReferences')]
    public function testRejectsQuestionsThatPointToASupportTheStudentDoesNotHave(string $text): void
    {
        $data = Fixtures::written();
        $data['questions'][0]['text'] = $text;

        try {
            $this->review($data);
            $this->fail('An exception was expected.');
        } catch (AiInvalidOutputException $e) {
            $this->assertStringContainsString('q1', $e->errors[0]);
            $this->assertStringContainsString('support', $e->errors[0]);
        }
    }

    public function testAcceptsMentioningTheLessonItself(): void
    {
        $data = Fixtures::written();
        $data['questions'][0]['text'] = 'D\'après la leçon, comment les rayons frappent-ils la zone chaude ?';

        $this->assertCount(3, $this->review($data)->questions);
    }

    public function testRejectsDuplicateOptions(): void
    {
        $data = Fixtures::written();
        $data['questions'][1]['distractors'][0] = 'très chauds et très secs !';

        $this->expectException(AiInvalidOutputException::class);
        $this->review($data);
    }

    public function testRejectsVagueOptions(): void
    {
        $data = Fixtures::written();
        $data['questions'][2]['distractors'][2] = 'Aucune de ces réponses';

        $this->expectException(AiInvalidOutputException::class);
        $this->review($data);
    }

    public function testRejectsAQuestionAlsoMarkedAsSkippedAndAnUnknownPlanId(): void
    {
        $data = Fixtures::written();
        $data['skipped'] = [['planId' => 'q1', 'reason' => 'x']];
        $data['questions'][2]['planId'] = 'q9';

        try {
            $this->review($data);
            $this->fail('An exception was expected.');
        } catch (AiInvalidOutputException $e) {
            $this->assertStringContainsString('q9 : planId absent du plan', implode(' ', $e->errors));
            $this->assertStringContainsString('q1 : présent à la fois', implode(' ', $e->errors));
            $this->assertStringContainsString('q3 : ni dans questions ni dans skipped', implode(' ', $e->errors));
        }
    }

    public function testRejectsAPlannedQuestionThatWasNeitherWrittenNorSkipped(): void
    {
        $data = Fixtures::written();
        unset($data['questions'][1]);
        $data['questions'] = array_values($data['questions']);

        $this->expectException(AiInvalidOutputException::class);
        $this->review($data);
    }

    public function testOnTheLastAttemptFaultyQuestionsAreDroppedAndTheRestKept(): void
    {
        $data = Fixtures::written();
        $data['questions'][0]['text'] = 'Regarde le schéma : quelle zone est-ce ?';

        $review = $this->review($data, true);

        $this->assertSame(['q2', 'q3'], array_map(static fn ($q) => $q->planId, $review->questions));
        $this->assertNotEmpty($review->notes);
        $this->assertStringContainsString('« Zone chaude »', implode(' ', $review->warnings));
    }

    public function testOnTheLastAttemptItStillFailsWhenNothingIsUsable(): void
    {
        $data = Fixtures::written();
        foreach ($data['questions'] as $i => $question) {
            $data['questions'][$i]['text'] = 'Regarde le schéma, quelle réponse est correcte ?';
        }

        $this->expectException(AiInvalidOutputException::class);
        $this->review($data, true);
    }

    public function testReportsSkippedQuestionsToTheUser(): void
    {
        $data = Fixtures::written();
        $skipped = array_pop($data['questions']);
        $data['skipped'] = [['planId' => $skipped['planId'], 'reason' => 'Données insuffisantes.']];

        $review = $this->review($data);

        $this->assertCount(2, $review->questions);
        $this->assertSame(['Une question sur « Diagramme de Marseille » n\'a pas pu être écrite de façon fiable : Données insuffisantes.'], $review->warnings);
    }

    /**
     * @param array<string, mixed> $fields replaces fields of the first question
     *
     * @return array<string, mixed>
     */
    private function withFirstQuestion(array $fields): array
    {
        $data = Fixtures::written();
        $data['questions'][0] = $fields + $data['questions'][0];

        return $data;
    }

    private function words(int $count): string
    {
        return implode(' ', array_fill(0, $count, 'mot')).' ?';
    }

    public function testAskAgainWhenAQuestionIsTooLongForPrimarySchool(): void
    {
        try {
            $this->review($this->withFirstQuestion(['text' => $this->words(25)]));
            $this->fail('An exception was expected.');
        } catch (AiInvalidOutputException $e) {
            $this->assertStringContainsString('q1 : énoncé trop long (26 mots, 20 au maximum pour école primaire)', $e->errors[0]);
        }
    }

    public function testTheSameLengthIsFineForHighSchool(): void
    {
        $review = $this->review($this->withFirstQuestion(['text' => $this->words(25)]), stage: SchoolStage::High);

        $this->assertCount(3, $review->questions);
    }

    public function testDataQuestionsMayCarryTheirDataInTheStatement(): void
    {
        $data = Fixtures::written();
        $data['questions'][2]['text'] = $this->words(40);

        $this->assertCount(3, $this->review($data)->questions, 'q3 is a dataInterpretation question');

        $this->expectException(AiInvalidOutputException::class);
        $this->review($this->withFirstQuestion(['text' => $this->words(40)]));
    }

    public function testRejectsTooLongAnswers(): void
    {
        $data = $this->withFirstQuestion(['distractors' => ['Très obliquement', implode(' ', array_fill(0, 14, 'mot')), 'Une seule fois par an']]);

        try {
            $this->review($data);
            $this->fail('An exception was expected.');
        } catch (AiInvalidOutputException $e) {
            $this->assertStringContainsString('proposition trop longue', $e->errors[0]);
        }

        $this->assertCount(3, $this->review($data, stage: SchoolStage::Middle)->questions, '14 words are fine for middle school');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function formalWordings(): iterable
    {
        yield 'caracteriser' => ['Le climat désertique se caractérise par une forte chaleur.'];
        yield 'caracteristique' => ['Quelle est la caractéristique du désert ?'];
        yield 'concernant' => ['Concernant les saisons, que sait-on du climat tropical ?'];
        yield 'principaux' => ['Quels sont les traits principaux du climat polaire ?'];
        yield 'particularite' => ['Quelle est la particularité du climat équatorial ?'];
        yield 'notamment' => ['Il pleut notamment en été.'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('formalWordings')]
    public function testRejectsAdultWordingForPrimaryAndMiddleSchool(string $text): void
    {
        $data = $this->withFirstQuestion(['text' => $text]);

        foreach ([SchoolStage::Primary, SchoolStage::Middle] as $stage) {
            try {
                $this->review($data, stage: $stage);
                $this->fail('An exception was expected for '.$stage->value);
            } catch (AiInvalidOutputException $e) {
                $this->assertStringContainsString('mot trop soutenu', implode(' ', $e->errors));
            }
        }

        $this->assertCount(3, $this->review($data, stage: SchoolStage::High)->questions);
    }

    public function testAlsoLooksAtTheExplanationAndTheAnswersForFormalWording(): void
    {
        $this->expectException(AiInvalidOutputException::class);
        $this->review($this->withFirstQuestion(['explanation' => 'Le climat se distingue par sa chaleur.']));
    }

    public function testDoesNotMistakeEverydayWordsForFormalOnes(): void
    {
        $data = $this->withFirstQuestion([
            'text' => 'Comment est le climat désertique ?',
            'explanation' => 'Dans le désert, il fait très chaud et il ne pleut pas.',
        ]);

        $this->assertCount(3, $this->review($data)->questions);
    }

    public function testRejectsTwoQuestionsInOne(): void
    {
        foreach (['Où se situe le climat polaire et quelles sont ses températures ?', 'Où est-il ? Comment est-il ?'] as $text) {
            try {
                $this->review($this->withFirstQuestion(['text' => $text]));
                $this->fail('An exception was expected.');
            } catch (AiInvalidOutputException $e) {
                $this->assertStringContainsString('deux questions en une', implode(' ', $e->errors));
            }
        }
    }

    public function testStyleProblemsDoNotDropAQuestionOnTheLastAttempt(): void
    {
        $review = $this->review($this->withFirstQuestion(['text' => $this->words(25)]), true);

        $this->assertCount(3, $review->questions, 'a heavy question is better than no question');
        $this->assertStringContainsString('énoncé trop long', implode(' ', $review->notes));
        $this->assertSame([], $review->warnings);
    }

    public function testHardProblemsStillDropAQuestionOnTheLastAttempt(): void
    {
        $review = $this->review($this->withFirstQuestion(['text' => 'Sur le schéma, où est la zone chaude ?']), true);

        $this->assertSame(['q2', 'q3'], array_map(static fn ($q) => $q->planId, $review->questions));
    }

    public function testRejectsAnExplanationThatPointsToTheSchema(): void
    {
        try {
            $this->review($this->withFirstQuestion(['explanation' => 'Sur le schéma de la Terre, les pôles sont au nord et au sud.']));
            $this->fail('An exception was expected.');
        } catch (AiInvalidOutputException $e) {
            $this->assertStringContainsString('l\'explication renvoie à un support', $e->errors[0]);
        }
    }

    public function testRejectsAQuestionThatPointsToWhatThePupilCannotSee(): void
    {
        foreach (['Si l\'on observe la Terre de part et d\'autre, où est la zone chaude ?', 'À partir du tableau, quel mois est le plus sec ?'] as $text) {
            try {
                $this->review($this->withFirstQuestion(['text' => $text]));
                $this->fail('An exception was expected.');
            } catch (AiInvalidOutputException $e) {
                $this->assertStringContainsString('renvoie à un support', implode(' ', $e->errors));
            }
        }
    }

    public function testRejectsQuestionsAboutWhatTheCourseMentions(): void
    {
        $this->expectException(AiInvalidOutputException::class);
        $this->review($this->withFirstQuestion(['text' => 'Quel milieu est explicitement mentionné dans la leçon ?']));
    }

    public function testDoesNotMistakeAScientificTableForASupport(): void
    {
        $data = $this->withFirstQuestion(['text' => 'Dans le tableau périodique, quel élément a pour symbole O ?']);

        $this->assertCount(3, $this->review($data, stage: SchoolStage::High)->questions);
    }
}
