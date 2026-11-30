<?php

namespace App\Command;

use App\Client\StructuredOutputClient;
use App\Dto\Ai\ImageBatch;
use App\Dto\Ai\ProviderImage;
use App\Entity\ProviderFile;
use App\Repository\ProviderFileRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:ai:purge-files', description: 'Deletes photos left at the AI provider (interrupted or failed deletions).')]
final readonly class PurgeProviderFilesCommand
{
    public function __construct(
        private ProviderFileRepository $files,
        private StructuredOutputClient $client,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'Only files uploaded more than this many minutes ago')] int $olderThan = 15,
    ): int {
        $pending = $this->files->findNotDeleted(new \DateTimeImmutable(\sprintf('-%d minutes', max(0, $olderThan))));
        if ([] === $pending) {
            $io->success('No file left at the provider.');

            return 0;
        }

        $byProvider = [];
        foreach ($pending as $file) {
            $byProvider[$file->getProvider()][] = $file;
        }

        $failures = 0;
        foreach ($byProvider as $provider => $files) {
            $batch = new ImageBatch($provider, array_map(static fn (ProviderFile $f) => new ProviderImage(
                $f->getLabel(), $f->getMimeType(), $f->getSizeBytes(), $f->getSha256(), $f->getUri(), $f->getRemoteName(), $f->getExpiresAt(),
            ), $files));
            $failed = $this->client->releaseImages($batch);

            foreach ($files as $file) {
                if (\in_array($file->getRemoteName(), $failed, true)) {
                    $file->markDeleteFailed();
                    ++$failures;
                } else {
                    $file->markDeleted();
                }
            }
        }
        $this->entityManager->flush();

        if ($failures > 0) {
            $io->warning(\sprintf('%d file(s) could not be deleted and will be retried.', $failures));

            return 1;
        }

        $io->success(\sprintf('%d file(s) deleted.', \count($pending)));

        return 0;
    }
}
