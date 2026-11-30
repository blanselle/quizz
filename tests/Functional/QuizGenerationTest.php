<?php

namespace App\Tests\Functional;

use App\Entity\AiCall;
use App\Entity\ProviderFile;
use App\Entity\Quiz;
use App\Entity\QuizGeneration;
use App\Enum\GenerationStatus;
use App\Enum\GradeLevel;
use App\Enum\ProviderFileStatus;
use App\Exception\AiException;
use App\Exception\AiQuotaExceededException;
use App\Tests\Support\FakeStructuredOutputClient;
use App\Tests\Support\Fixtures;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class QuizGenerationTest extends ApiTestCase
{
    private FakeStructuredOutputClient $ai;
    private EntityManagerInterface $em;

    /** @var list<string> */
    private array $temporaryFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        // The fake provider lives in the container: keep it across the requests of a test.
        $this->client->disableReboot();
        $this->ai = static::getContainer()->get(FakeStructuredOutputClient::class);
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
    }

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    private function photo(string $format = 'jpeg', ?string $content = null, string $mime = 'image/jpeg'): UploadedFile
    {
        if (null === $content) {
            $image = imagecreatetruecolor(200, 100);
            ob_start();
            match ($format) {
                'png' => imagepng($image),
                'gif' => imagegif($image),
                default => imagejpeg($image),
            };
            $content = (string) ob_get_clean();
        }

        $path = tempnam(sys_get_temp_dir(), 'photo');
        file_put_contents($path, $content);
        $this->temporaryFiles[] = $path;

        return new UploadedFile($path, 'page.'.$format, $mime, null, true);
    }

    /**
     * @param list<UploadedFile>|null  $photos
     * @param string|list<string>|null $gradeLevel null leaves the field out
     *
     * @return array<string, mixed>
     */
    private function generate(?array $photos = null, ?string $token = null, string $field = 'photos', string|array|null $gradeLevel = 'cm2'): array
    {
        $photos ??= [$this->photo(), $this->photo()];
        $server = ['HTTP_ACCEPT' => 'application/json'];
        if (null !== $token) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer '.$token;
        }

        $this->client->request('POST', '/api/quizzes', null === $gradeLevel ? [] : ['gradeLevel' => $gradeLevel], [$field => $photos], $server);

        return json_decode($this->client->getResponse()->getContent() ?: '[]', true) ?? [];
    }

    private function token(string $email = 'user@example.com'): string
    {
        $this->register($email);

        return $this->login($email)['token'];
    }

    private function queueHappyPath(): void
    {
        $this->ai->enqueue('analysis', Fixtures::lesson());
        $this->ai->enqueue('plan', Fixtures::plan());
        $this->ai->enqueue('write', Fixtures::written());
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyLesson(): array
    {
        return ['containsLessonContent' => false, 'title' => '', 'subject' => '', 'summary' => '', 'pages' => [], 'sections' => [], 'concepts' => [], 'visualDocuments' => [], 'studentAnswers' => [], 'extractionWarnings' => []];
    }

    private function lastGeneration(): QuizGeneration
    {
        $this->em->clear();

        return $this->em->getRepository(QuizGeneration::class)->findOneBy([], ['id' => 'DESC']) ?? $this->fail('No generation was stored.');
    }

    /**
     * @return list<ProviderFile>
     */
    private function files(): array
    {
        $this->em->clear();

        return $this->em->getRepository(ProviderFile::class)->findBy([], ['id' => 'ASC']);
    }

    public function testGeneratesAQuizFromPhotos(): void
    {
        $token = $this->token();
        $this->queueHappyPath();

        $quiz = $this->generate(token: $token);

        $this->assertResponseStatusCodeSame(201);
        $this->assertSame('Les zones climatiques', $quiz['title']);
        $this->assertSame('Géographie', $quiz['subject']);
        $this->assertCount(3, $quiz['questions']);
        foreach ($quiz['questions'] as $question) {
            $this->assertCount(4, $question['choices']);
            $this->assertCount(1, array_filter($question['choices'], static fn (array $c) => $c['correct']));
            $this->assertNotEmpty($question['explanation']);
        }
        $first = $quiz['questions'][0];
        $this->assertSame('Perpendiculairement', current(array_filter($first['choices'], static fn (array $c) => $c['correct']))['text']);
        $this->assertSame([['code' => 'extraction', 'message' => 'Page 2 : La carte est coloriée, sa légende est coupée.']], $quiz['warnings']);
        $this->assertArrayNotHasKey('evidence', $first);
    }

    public function testRunsTheThreeStagesInOrderAndOnlyTheFirstSeesThePhotos(): void
    {
        $token = $this->token();
        $this->queueHappyPath();

        $this->generate(token: $token);

        $this->assertSame(['analysis', 'plan', 'write'], array_map(static fn ($r) => $r->stage, $this->ai->requests));
        [$analysis, $plan, $write] = $this->ai->requests;

        $this->assertCount(2, $analysis->images->images);
        $this->assertSame('image/jpeg', $analysis->images->images[0]->mimeType);
        $this->assertNull($plan->images);
        $this->assertNull($write->images);

        $this->assertStringContainsString('Maximum 15 questions', $plan->systemInstruction);
        $this->assertStringContainsString('Zone chaude', $plan->prompt);
        $this->assertStringContainsString('Perpendiculairement', json_encode(Fixtures::written()));
        $this->assertStringContainsString('PLAN DU QUIZ', $write->prompt);
        $this->assertStringContainsString('Les rayons du soleil frappent la terre perpendiculairement', $write->prompt);
    }

    public function testStudentAnswersNeverReachThePlanNorTheWriter(): void
    {
        $token = $this->token();
        $lesson = Fixtures::lesson();
        $lesson['studentAnswers'] = [['page' => 2, 'text' => 'REPONSE-ELEVE-SECRETE']];
        $this->ai->enqueue('analysis', $lesson);
        $this->ai->enqueue('plan', Fixtures::plan());
        $this->ai->enqueue('write', Fixtures::written());

        $this->generate(token: $token);

        $this->assertResponseStatusCodeSame(201);
        foreach ($this->ai->requests as $request) {
            $this->assertStringNotContainsString('REPONSE-ELEVE-SECRETE', $request->prompt);
        }
    }

    public function testStoresEverythingTheAuditNeeds(): void
    {
        $token = $this->token();
        $this->queueHappyPath();

        $quiz = $this->generate(token: $token);

        $generation = $this->lastGeneration();
        $this->assertSame(GenerationStatus::Completed, $generation->getStatus());
        $this->assertNotNull($generation->getFinishedAt());
        $this->assertSame('fake', $generation->getProvider());
        $this->assertCount(2, $generation->getImages());
        $this->assertSame('Page 1', $generation->getImages()[0]['label']);
        $this->assertSame(64, \strlen($generation->getImages()[0]['sha256']));
        $this->assertSame('Les zones climatiques', $generation->getLesson()['title']);
        $this->assertCount(3, $generation->getPlan()['questions']);

        $calls = $this->em->getRepository(AiCall::class)->findBy(['generation' => $generation], ['id' => 'ASC']);
        $this->assertSame(['analysis', 'plan', 'write'], array_map(static fn (AiCall $c) => $c->getStage(), $calls));
        foreach ($calls as $call) {
            $this->assertSame(1, $call->getAttempt());
            $this->assertSame('fake', $call->getProvider());
            $this->assertSame('fake-model-1', $call->getModelVersion());
            $this->assertMatchesRegularExpression('/^(analysis|plan|write)@[0-9a-f]{8}$/', $call->getPromptVersion());
            $this->assertSame('STOP', $call->getFinishReason());
            $this->assertSame(1000, $call->getPromptTokens());
            $this->assertSame(200, $call->getCompletionTokens());
            $this->assertSame(30, $call->getThoughtTokens());
            $this->assertSame(400, $call->getImageTokens());
            $this->assertSame(1230, $call->getTotalTokens());
            $this->assertNotNull($call->getDurationMs());
            $this->assertTrue($call->isSuccessful());
            $this->assertSame(['fake' => true, 'stage' => $call->getStage()], $call->getResponse());
            $this->assertNotEmpty($call->getOutput());
            $this->assertNotEmpty($call->getPrompt());
        }

        $stored = $this->em->getRepository(Quiz::class)->find($quiz['id']);
        $this->assertSame($generation->getId(), $stored->getGeneration()->getId());
        $this->assertSame('q3', $stored->getQuestions()->last()->getPlanId());
        $this->assertSame(['v1', 'c2'], $stored->getQuestions()->last()->getSourceIds());
    }

    public function testDeletesThePhotosAtTheProviderOnceAnalysed(): void
    {
        $token = $this->token();
        $this->queueHappyPath();

        $this->generate(token: $token);

        $this->assertSame(['files/fake-1', 'files/fake-2'], $this->ai->released);
        $files = $this->files();
        $this->assertCount(2, $files);
        foreach ($files as $file) {
            $this->assertSame(ProviderFileStatus::Deleted, $file->getStatus());
            $this->assertNotNull($file->getDeletedAt());
            $this->assertSame('fake', $file->getProvider());
        }
    }

    public function testDeletesThePhotosEvenWhenTheAnalysisFails(): void
    {
        $token = $this->token();
        $this->ai->enqueue('analysis', new AiException('boom'));

        $this->generate(token: $token);

        $this->assertResponseStatusCodeSame(502);
        $this->assertSame(['files/fake-1', 'files/fake-2'], $this->ai->released);
        $generation = $this->lastGeneration();
        $this->assertSame(GenerationStatus::Failed, $generation->getStatus());
        $this->assertSame('analysis', $generation->getFailedStage());
        foreach ($this->files() as $file) {
            $this->assertSame(ProviderFileStatus::Deleted, $file->getStatus());
        }
    }

    public function testRecordsFilesThatCouldNotBeDeletedThenPurgesThem(): void
    {
        $token = $this->token();
        $this->queueHappyPath();
        $this->ai->undeletable = ['files/fake-1'];

        $this->generate(token: $token);

        $this->assertResponseStatusCodeSame(201, 'a failed deletion must not fail the quiz');
        $statuses = array_map(static fn (ProviderFile $f) => $f->getStatus(), $this->files());
        $this->assertSame([ProviderFileStatus::DeleteFailed, ProviderFileStatus::Deleted], $statuses);

        $this->ai->undeletable = [];
        $application = new Application($this->client->getKernel());
        $tester = new CommandTester($application->find('app:ai:purge-files'));

        $tester->execute([]);
        $this->assertStringContainsString('No file left', $tester->getDisplay(), 'a recent file may belong to a generation still running');
        $this->assertSame(ProviderFileStatus::DeleteFailed, $this->files()[0]->getStatus());

        $this->em->getConnection()->executeStatement("UPDATE provider_file SET created_at = created_at - interval '1 hour'");
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        $this->assertStringContainsString('1 file(s) deleted', $tester->getDisplay());
        $this->assertContains('files/fake-1', $this->ai->released);
        $this->assertSame([ProviderFileStatus::Deleted, ProviderFileStatus::Deleted], array_map(static fn (ProviderFile $f) => $f->getStatus(), $this->files()));
    }

    public function testPurgeDoesNothingWhenNoFileIsLeft(): void
    {
        $application = new Application($this->client->getKernel());
        $tester = new CommandTester($application->find('app:ai:purge-files'));

        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        $this->assertStringContainsString('No file left', $tester->getDisplay());
    }

    public function testReportsAFailedUpload(): void
    {
        $token = $this->token();
        $this->ai->uploadFailure = new AiException('upload failed');

        $this->generate(token: $token);

        $this->assertResponseStatusCodeSame(502);
        $generation = $this->lastGeneration();
        $this->assertSame('upload', $generation->getFailedStage());
        $this->assertSame([], $this->ai->requests);
    }

    public function testQuotaExhaustionIsAnExplicitRetryLaterAnswer(): void
    {
        $token = $this->token();
        $this->ai->enqueue('analysis', Fixtures::lesson());
        $this->ai->enqueue('plan', new AiQuotaExceededException('quota'));

        $this->generate(token: $token);

        $this->assertResponseStatusCodeSame(503);
        $this->assertSame('60', $this->client->getResponse()->headers->get('Retry-After'));
        $generation = $this->lastGeneration();
        $this->assertSame('plan', $generation->getFailedStage());
        $this->assertNotNull($generation->getLesson(), 'the analysis already done is kept');
        $this->assertSame(['files/fake-1', 'files/fake-2'], $this->ai->released);
    }

    public function testRejectsPhotosWithoutLessonContent(): void
    {
        $token = $this->token();
        $this->ai->enqueue('analysis', $this->emptyLesson());

        $this->generate(token: $token);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSame(['analysis'], array_map(static fn ($r) => $r->stage, $this->ai->requests), 'plan and write are not paid for');
        $this->assertSame(GenerationStatus::Failed, $this->lastGeneration()->getStatus());
        $this->assertSame(['files/fake-1', 'files/fake-2'], $this->ai->released);
    }

    public function testAsksAgainWhenTheModelBreaksARuleThenUsesTheCorrection(): void
    {
        $token = $this->token();
        $broken = Fixtures::written();
        $broken['questions'][0]['text'] = 'Regarde le schéma : comment frappent les rayons ?';
        $this->ai->enqueue('analysis', Fixtures::lesson());
        $this->ai->enqueue('plan', Fixtures::plan());
        $this->ai->enqueue('write', $broken);
        $this->ai->enqueue('write', Fixtures::written());

        $quiz = $this->generate(token: $token);

        $this->assertResponseStatusCodeSame(201);
        $this->assertCount(3, $quiz['questions']);
        $writes = $this->ai->requestsFor('write');
        $this->assertCount(2, $writes);
        $this->assertStringContainsString('rejetée', $writes[1]->prompt);
        $this->assertStringContainsString('q1', $writes[1]->prompt);

        $calls = $this->em->getRepository(AiCall::class)->findBy(['generation' => $this->lastGeneration(), 'stage' => 'write'], ['id' => 'ASC']);
        $this->assertFalse($calls[0]->isSuccessful());
        $this->assertStringContainsString('Invalid output', (string) $calls[0]->getErrorMessage());
        $this->assertTrue($calls[1]->isSuccessful());
        $this->assertSame(2, $calls[1]->getAttempt());
    }

    public function testKeepsTheValidQuestionsWhenTheSecondAttemptIsStillFaulty(): void
    {
        $token = $this->token();
        $broken = Fixtures::written();
        $broken['questions'][0]['text'] = 'Regarde le schéma : comment frappent les rayons ?';
        $this->ai->enqueue('analysis', Fixtures::lesson());
        $this->ai->enqueue('plan', Fixtures::plan());
        $this->ai->enqueue('write', $broken);
        $this->ai->enqueue('write', $broken);

        $quiz = $this->generate(token: $token);

        $this->assertResponseStatusCodeSame(201);
        $this->assertCount(2, $quiz['questions']);
        $messages = array_column($quiz['warnings'], 'message');
        $this->assertStringContainsString('« Zone chaude »', implode(' ', $messages));
    }

    public function testFailsWhenNoQuestionSurvives(): void
    {
        $token = $this->token();
        $broken = Fixtures::written();
        foreach ($broken['questions'] as $i => $question) {
            $broken['questions'][$i]['text'] = 'Regarde le schéma : quelle est la réponse ?';
        }
        $this->ai->enqueue('analysis', Fixtures::lesson());
        $this->ai->enqueue('plan', Fixtures::plan());
        $this->ai->enqueue('write', $broken);
        $this->ai->enqueue('write', $broken);

        $this->generate(token: $token);

        $this->assertResponseStatusCodeSame(502);
        $this->assertSame('write', $this->lastGeneration()->getFailedStage());
    }

    public function testAsksAgainWhenAPageYieldedNothing(): void
    {
        $token = $this->token();
        $gap = Fixtures::lesson();
        $gap['visualDocuments'] = [];
        $this->ai->enqueue('analysis', $gap);
        $this->ai->enqueue('analysis', Fixtures::lesson());
        $this->ai->enqueue('plan', Fixtures::plan());
        $this->ai->enqueue('write', Fixtures::written());

        $quiz = $this->generate(token: $token);

        $this->assertResponseStatusCodeSame(201);
        $this->assertSame([], array_values(array_filter($quiz['warnings'], static fn (array $w) => str_contains($w['message'], 'n\'a pas pu être extrait'))));
        $analyses = $this->ai->requestsFor('analysis');
        $this->assertCount(2, $analyses);
        $this->assertStringContainsString('La page 2', $analyses[1]->prompt);
        $this->assertSame($analyses[0]->images, $analyses[1]->images, 'the photos are not uploaded again for the retry');
        $this->assertSame(2, $this->ai->uploaded);
    }

    public function testFallsBackToTheFirstAnalysisAndWarnsWhenTheRetryIsBlockedByTheProvider(): void
    {
        $token = $this->token();
        $gap = Fixtures::lesson();
        $gap['visualDocuments'] = [];
        $this->ai->enqueue('analysis', $gap);
        $this->ai->enqueue('analysis', new AiException('blocked', finishReason: 'RECITATION'));
        $this->ai->enqueue('analysis', new AiException('must not be reached'));
        $this->ai->enqueue('plan', Fixtures::plan());
        // The first analysis has no visual document: the plan loses q3, so the writer is only asked for q1 and q2.
        $written = Fixtures::written();
        array_pop($written['questions']);
        $this->ai->enqueue('write', $written);

        $quiz = $this->generate(token: $token);

        $this->assertResponseStatusCodeSame(201);
        $messages = array_column($quiz['warnings'], 'message');
        $this->assertContains('Page 2 : Le contenu de cette page n\'a pas pu être extrait. Photographiez-la à nouveau, bien à plat, dans le bon sens et en pleine lumière.', $messages);
    }

    public function testDropsATableWhoseColumnsDoNotAddUp(): void
    {
        $token = $this->token();
        $shifted = Fixtures::lesson();
        $shifted['visualDocuments'][0]['table']['headers'] = ['F', 'M'];
        $shifted['visualDocuments'][0]['table']['rows'] = [['cells' => ['T', '5', '6']]];
        $this->ai->enqueue('analysis', $shifted);
        $this->ai->enqueue('analysis', $shifted);
        $this->ai->enqueue('plan', Fixtures::plan());
        $this->ai->enqueue('write', Fixtures::written());

        $quiz = $this->generate(token: $token);

        $this->assertResponseStatusCodeSame(201);
        $this->assertStringContainsString('Le tableau « Diagramme ombrothermique de Marseille » n\'a pas pu être recopié correctement', implode(' ', array_column($quiz['warnings'], 'message')));
        $lesson = $this->lastGeneration()->getLesson();
        $this->assertSame([], $lesson['visualDocuments'][0]['table']['rows']);
        $this->assertFalse($lesson['visualDocuments'][0]['dataComplete']);
        $plan = $this->ai->requestsFor('plan')[0];
        $this->assertStringNotContainsString('"5"', $plan->prompt, 'the misaligned values are not used');
    }

    public function testRequiresAuthentication(): void
    {
        $this->generate();

        $this->assertResponseStatusCodeSame(401);
        $this->assertSame([], $this->ai->requests);
    }

    public function testRequiresBetweenOneAndTenPhotos(): void
    {
        $token = $this->token();

        $this->generate([], $token);
        $this->assertResponseStatusCodeSame(422);

        $this->generate(array_map(fn () => $this->photo(), range(1, 11)), $token);
        $this->assertResponseStatusCodeSame(422);

        $this->generate([$this->photo()], $token, 'pictures');
        $this->assertResponseStatusCodeSame(422);

        $this->assertSame([], $this->ai->requests);
        $this->assertSame(0, $this->em->getRepository(QuizGeneration::class)->count([]));
    }

    public function testRejectsFilesThatAreNotSupportedImages(): void
    {
        $token = $this->token();

        $this->generate([$this->photo('txt', 'just text', 'text/plain')], $token);
        $this->assertResponseStatusCodeSame(422);

        $this->generate([$this->photo('gif')], $token);
        $this->assertResponseStatusCodeSame(422);

        $this->generate([$this->photo('jpeg', '<?php echo 1;', 'image/jpeg')], $token);
        $this->assertResponseStatusCodeSame(422);

        $this->assertSame([], $this->ai->requests);
        $this->assertSame(0, $this->ai->uploaded);
    }

    public function testLimitsHowOftenAUserCanGenerate(): void
    {
        $token = $this->token();
        for ($i = 0; $i < 10; ++$i) {
            $this->ai->enqueue('analysis', $this->emptyLesson());
            $this->generate([$this->photo()], $token);
            $this->assertResponseStatusCodeSame(422);
        }

        $this->generate([$this->photo()], $token);

        $this->assertResponseStatusCodeSame(429);
        $this->assertNotNull($this->client->getResponse()->headers->get('Retry-After'));
        $this->assertCount(10, $this->ai->requests, 'the provider is not called once the limit is reached');
    }

    public function testEachUserOnlySeesTheirOwnQuizzes(): void
    {
        $alice = $this->token('alice@example.com');
        $bob = $this->token('bob@example.com');
        $this->queueHappyPath();
        $quiz = $this->generate(token: $alice);

        $own = $this->request('GET', '/api/quizzes', token: $alice);
        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $own);

        $theirs = $this->request('GET', '/api/quizzes', token: $bob);
        $this->assertResponseIsSuccessful();
        $this->assertSame([], $theirs);

        $this->request('GET', '/api/quizzes/'.$quiz['id'], token: $bob);
        $this->assertResponseStatusCodeSame(403);

        $item = $this->request('GET', '/api/quizzes/'.$quiz['id'], token: $alice);
        $this->assertResponseIsSuccessful();
        $this->assertCount(3, $item['questions']);

        $this->request('DELETE', '/api/quizzes/'.$quiz['id'], token: $bob);
        $this->assertResponseStatusCodeSame(403);

        $this->request('DELETE', '/api/quizzes/'.$quiz['id'], token: $alice);
        $this->assertResponseStatusCodeSame(204);
        $this->em->clear();
        $this->assertSame(0, $this->em->getRepository(Quiz::class)->count([]));
        $this->assertSame(1, $this->em->getRepository(QuizGeneration::class)->count([]), 'the audit trail survives the deletion of the quiz');
    }

    public function testQuizzesAreListedFromTheNewestAndRequireAToken(): void
    {
        $token = $this->token();
        foreach ([1, 2] as $_) {
            $this->queueHappyPath();
            $this->generate(token: $token);
        }

        $list = $this->request('GET', '/api/quizzes', token: $token);
        $this->assertSame([2, 1], array_column($list, 'id'));

        $this->request('GET', '/api/quizzes');
        $this->assertResponseStatusCodeSame(401);
    }

    public function testTheGradeLevelIsRequired(): void
    {
        $token = $this->token();

        $body = $this->generate(token: $token, gradeLevel: null);
        $this->assertResponseStatusCodeSame(422);
        $this->assertStringContainsString('"gradeLevel" field is required', $body['detail']);
        $this->assertStringContainsString('cp, ce1, ce2, cm1, cm2, 6e, 5e, 4e, 3e, 2nde, 1ere, terminale', $body['detail']);

        foreach (['', 'ce9', 'licence', ['cm2']] as $invalid) {
            $this->generate(token: $token, gradeLevel: $invalid);
            $this->assertResponseStatusCodeSame(422, 'rejected: '.json_encode($invalid));
        }

        $this->assertSame([], $this->ai->requests, 'no call to the provider');
        $this->assertSame(0, $this->ai->uploaded, 'no photo is sent');
        $this->assertSame(0, $this->em->getRepository(QuizGeneration::class)->count([]));
    }

    public function testAnInvalidLevelDoesNotUseUpTheHourlyLimit(): void
    {
        $token = $this->token();
        for ($i = 0; $i < 12; ++$i) {
            $this->generate([$this->photo()], $token, gradeLevel: 'nope');
            $this->assertResponseStatusCodeSame(422);
        }

        $this->queueHappyPath();
        $this->generate(token: $token);

        $this->assertResponseStatusCodeSame(201);
    }

    public function testAcceptsTheLevelWhateverTheSpelling(): void
    {
        $token = $this->token();

        foreach (['CM2' => 'cm2', ' 6ème ' => '6e', '1ère' => '1ere', 'Terminale' => 'terminale'] as $sent => $stored) {
            $this->queueHappyPath();
            $quiz = $this->generate(token: $token, gradeLevel: $sent);

            $this->assertResponseStatusCodeSame(201, $sent);
            $this->assertSame($stored, $quiz['gradeLevel']);
        }
    }

    public function testTheLevelIsStoredOnTheQuizAndOnItsGeneration(): void
    {
        $token = $this->token();
        $this->queueHappyPath();

        $quiz = $this->generate(token: $token, gradeLevel: '5e');

        $this->assertSame('5e', $quiz['gradeLevel']);
        $this->assertSame(GradeLevel::Cinquieme, $this->lastGeneration()->getGradeLevel());
        $this->assertSame(GradeLevel::Cinquieme, $this->em->getRepository(Quiz::class)->find($quiz['id'])->getGradeLevel());

        $read = $this->request('GET', '/api/quizzes/'.$quiz['id'], token: $token);
        $this->assertSame('5e', $read['gradeLevel']);
    }

    public function testThePlanAndTheWriterAreToldTheLevelButTheAnalysisIsNot(): void
    {
        $token = $this->token();
        $this->queueHappyPath();

        $this->generate(token: $token, gradeLevel: 'cm2');

        [$analysis, $plan, $write] = $this->ai->requests;
        $this->assertStringNotContainsString('CM2', $analysis->systemInstruction.$analysis->prompt, 'the reading of the photos must not be influenced by the level');

        $this->assertStringContainsString('élèves de CM2 (école primaire)', $plan->systemInstruction);
        $this->assertStringStartsWith("NIVEAU : CM2 (école primaire)\n", $plan->prompt);
        $this->assertStringContainsString('élèves de CM2 (école primaire)', $write->systemInstruction);
        $this->assertStringStartsWith("NIVEAU : CM2 (école primaire)\n", $write->prompt);
        $this->assertStringContainsString('environ 15 mots', $write->systemInstruction);
        $this->assertStringNotContainsString('{{', $plan->systemInstruction.$write->systemInstruction);
    }

    public function testTheLanguageRulesFollowTheSchoolStage(): void
    {
        $token = $this->token();
        $this->queueHappyPath();

        $this->generate(token: $token, gradeLevel: '2nde');

        $write = $this->ai->requestsFor('write')[0];
        $this->assertStringContainsString('élèves de 2nde (lycée)', $write->systemInstruction);
        $this->assertStringContainsString('terminologie du cours', $write->systemInstruction);
        $this->assertStringNotContainsString('environ 15 mots', $write->systemInstruction);
    }

    public function testThePromptVersionRecordsWhichLanguageRulesWereUsed(): void
    {
        $token = $this->token();
        $this->queueHappyPath();
        $this->generate(token: $token, gradeLevel: 'cm2');
        $primary = $this->em->getRepository(AiCall::class)->findOneBy(['stage' => 'write'])->getPromptVersion();

        $this->queueHappyPath();
        $this->generate(token: $token, gradeLevel: 'terminale');
        $this->em->clear();
        $versions = array_map(static fn (AiCall $c) => $c->getPromptVersion(), $this->em->getRepository(AiCall::class)->findBy(['stage' => 'write'], ['id' => 'ASC']));

        $this->assertSame($primary, $versions[0]);
        $this->assertNotSame($versions[0], $versions[1]);
    }

    public function testASchoolLevelDrivesWhatTheReviewerAccepts(): void
    {
        $token = $this->token();
        $heavy = Fixtures::written();
        $heavy['questions'][0]['text'] = 'Dans la zone chaude, comment les rayons du soleil frappent-ils la surface de la planète Terre tout au long de toute l\'année entière ?';
        $this->ai->enqueue('analysis', Fixtures::lesson());
        $this->ai->enqueue('plan', Fixtures::plan());
        $this->ai->enqueue('write', $heavy);
        $this->ai->enqueue('write', Fixtures::written());

        $this->generate(token: $token, gradeLevel: 'cm2');

        $this->assertCount(2, $this->ai->requestsFor('write'), 'too long for primary school: the model is asked again');
        $this->assertStringContainsString('énoncé trop long', $this->ai->requestsFor('write')[1]->prompt);

        $this->ai->enqueue('analysis', Fixtures::lesson());
        $this->ai->enqueue('plan', Fixtures::plan());
        $this->ai->enqueue('write', $heavy);

        $this->generate(token: $token, gradeLevel: 'terminale');

        $this->assertCount(3, $this->ai->requestsFor('write'), 'the same question is fine for high school: no new request');
    }

    public function testTheOpenApiDocumentRequiresAndListsTheLevels(): void
    {
        $this->client->request('GET', '/api/docs.jsonopenapi', server: ['HTTP_ACCEPT' => 'application/vnd.openapi+json']);
        $this->assertResponseIsSuccessful();

        $document = json_decode($this->client->getResponse()->getContent(), true);
        $schema = $document['paths']['/api/quizzes']['post']['requestBody']['content']['multipart/form-data']['schema'];

        $this->assertContains('gradeLevel', $schema['required']);
        $this->assertContains('photos', $schema['required']);
        $this->assertSame(GradeLevel::VALUES, $schema['properties']['gradeLevel']['enum']);
    }
}
