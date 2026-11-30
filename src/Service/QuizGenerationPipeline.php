<?php

namespace App\Service;

use App\Client\StructuredOutputClient;
use App\Dto\Ai\ImageBatch;
use App\Dto\Ai\ImageData;
use App\Dto\Ai\ProviderImage;
use App\Dto\Analysis\LessonAnalysis;
use App\Entity\ProviderFile;
use App\Entity\Quiz;
use App\Entity\QuizGeneration;
use App\Entity\User;
use App\Enum\GradeLevel;
use App\Exception\NoLessonContentException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * Photos in, quiz out: analysis → plan → questions, one stage after the other.
 * Every step is stored (see QuizGeneration), and the photos never outlive the analysis stage.
 */
final readonly class QuizGenerationPipeline
{
    public function __construct(
        private StructuredOutputClient $client,
        private EntityManagerInterface $entityManager,
        private LessonAnalyzer $analyzer,
        private QuizPlanner $planner,
        private QuizWriter $writer,
        private QuizAssembler $assembler,
        private NormalizerInterface $normalizer,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param list<ImageData> $images
     */
    public function generate(User $owner, array $images, GradeLevel $gradeLevel): Quiz
    {
        $generation = new QuizGeneration($owner, $this->client->name(), $gradeLevel);
        $generation->setImages(array_map(static fn (ImageData $i, int $n) => [
            'label' => \sprintf('Page %d', $n + 1),
            'mimeType' => $i->mimeType,
            'sizeBytes' => $i->size(),
            'width' => $i->width,
            'height' => $i->height,
            'sha256' => $i->sha256,
        ], $images, array_keys($images)));
        $this->entityManager->persist($generation);
        $this->entityManager->flush();

        $stage = 'upload';
        try {
            $lesson = $this->analyze($generation, $images, $stage);
            $generation->setLesson($this->normalizer->normalize($lesson));
            $this->entityManager->flush();

            if (!$lesson->containsLessonContent) {
                throw new NoLessonContentException('No usable lesson was found on the photos. Photograph the pages of the lesson, flat and in full light.');
            }

            $stage = 'plan';
            $planReview = $this->planner->plan($generation, $lesson);
            $generation->setPlan($this->normalizer->normalize($planReview->plan) + ['notes' => $planReview->notes]);
            $this->entityManager->flush();

            $stage = 'write';
            $written = $this->writer->write($generation, $lesson, $planReview->plan);

            $stage = 'assemble';
            $warnings = $this->warnings($lesson, $planReview->warnings, $written->warnings);
            $generation->setWarnings(['notes' => [...$planReview->notes, ...$written->notes]]);
            $quiz = $this->assembler->assemble($owner, $generation, $lesson, $planReview->plan, $written, $warnings);
            $this->entityManager->persist($quiz);
            $generation->complete();
            $this->entityManager->flush();

            return $quiz;
        } catch (\Throwable $e) {
            $this->recordFailure($generation, $stage, $e);

            throw $e;
        }
    }

    /**
     * @param list<ImageData> $images
     */
    private function analyze(QuizGeneration $generation, array $images, string &$stage): LessonAnalysis
    {
        $batch = $this->client->uploadImages($images);
        $files = [];
        try {
            foreach ($batch->images as $image) {
                $file = $this->toFile($generation, $batch, $image);
                $this->entityManager->persist($file);
                $files[$file->getRemoteName()] = $file;
            }
            $this->entityManager->flush();

            $stage = 'analysis';

            return $this->analyzer->analyze($generation, $batch);
        } finally {
            $this->release($batch, $files);
        }
    }

    /**
     * Deletes the photos at the provider as soon as the analysis is over (or has failed).
     *
     * @param array<string, ProviderFile> $files
     */
    private function release(ImageBatch $batch, array $files): void
    {
        $failed = $this->client->releaseImages($batch);

        foreach ($files as $remoteName => $file) {
            \in_array($remoteName, $failed, true) ? $file->markDeleteFailed() : $file->markDeleted();
        }

        try {
            $this->entityManager->flush();
        } catch (\Throwable $e) {
            $this->logger->error('Could not record the deletion of provider files.', ['exception' => $e]);
        }
    }

    private function toFile(QuizGeneration $generation, ImageBatch $batch, ProviderImage $image): ProviderFile
    {
        return new ProviderFile(
            $generation,
            $batch->provider,
            (string) $image->remoteName,
            $image->uri,
            $image->label,
            $image->mimeType,
            $image->sizeBytes,
            $image->sha256,
            $image->expiresAt,
        );
    }

    /**
     * @param list<string> $planWarnings
     * @param list<string> $writerWarnings
     *
     * @return list<array{code: string, message: string}>
     */
    private function warnings(LessonAnalysis $lesson, array $planWarnings, array $writerWarnings): array
    {
        $warnings = [];
        foreach ($lesson->extractionWarnings as $warning) {
            $warnings[] = [
                'code' => 'extraction',
                'message' => $warning->page > 0 ? \sprintf('Page %d : %s', $warning->page, $warning->message) : $warning->message,
            ];
        }
        foreach ($planWarnings as $message) {
            $warnings[] = ['code' => 'plan', 'message' => $message];
        }
        foreach ($writerWarnings as $message) {
            $warnings[] = ['code' => 'writer', 'message' => $message];
        }

        return $warnings;
    }

    private function recordFailure(QuizGeneration $generation, string $stage, \Throwable $e): void
    {
        try {
            if (!$this->entityManager->isOpen()) {
                return;
            }
            $generation->fail($stage, $e->getMessage());
            $this->entityManager->flush();
        } catch (\Throwable $inner) {
            $this->logger->error('Could not record a failed quiz generation.', ['exception' => $inner]);
        }
    }
}
