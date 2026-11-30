<?php

namespace App\Tests\Support;

use App\Client\StructuredOutputClient;
use App\Dto\Ai\ImageBatch;
use App\Dto\Ai\ProviderImage;
use App\Dto\Ai\StructuredRequest;
use App\Dto\Ai\StructuredResponse;
use App\Dto\Ai\TokenUsage;

/**
 * Stands in for the AI provider in tests: answers are queued per stage, nothing reaches the network.
 */
final class FakeStructuredOutputClient implements StructuredOutputClient
{
    /** @var array<string, list<array<string, mixed>|\Throwable>> */
    private array $queue = [];

    /** @var list<StructuredRequest> */
    public array $requests = [];

    public int $uploaded = 0;

    /** @var list<string> */
    public array $released = [];

    /** @var list<string> remote names whose deletion "fails" */
    public array $undeletable = [];

    public ?\Throwable $uploadFailure = null;

    /**
     * @param array<string, mixed>|\Throwable $response
     */
    public function enqueue(string $stage, array|\Throwable $response): void
    {
        $this->queue[$stage][] = $response;
    }

    public function name(): string
    {
        return 'fake';
    }

    public function uploadImages(array $images): ImageBatch
    {
        if (null !== $this->uploadFailure) {
            throw $this->uploadFailure;
        }

        $provider = [];
        foreach (array_values($images) as $index => $image) {
            ++$this->uploaded;
            $provider[] = new ProviderImage(
                \sprintf('Page %d', $index + 1),
                $image->mimeType,
                $image->size(),
                $image->sha256,
                \sprintf('https://fake.test/files/fake-%d', $this->uploaded),
                \sprintf('files/fake-%d', $this->uploaded),
                new \DateTimeImmutable('+2 days'),
            );
        }

        return new ImageBatch($this->name(), $provider);
    }

    public function releaseImages(ImageBatch $batch): array
    {
        $failed = [];
        foreach ($batch->images as $image) {
            if (\in_array($image->remoteName, $this->undeletable, true)) {
                $failed[] = (string) $image->remoteName;
                continue;
            }
            $this->released[] = (string) $image->remoteName;
        }

        return $failed;
    }

    public function generate(StructuredRequest $request): StructuredResponse
    {
        $this->requests[] = $request;

        $next = array_shift($this->queue[$request->stage]) ?? throw new \LogicException(\sprintf('No fake response queued for stage "%s".', $request->stage));
        if ($next instanceof \Throwable) {
            throw $next;
        }

        return new StructuredResponse($next, ['fake' => true, 'stage' => $request->stage], $this->name(), 'fake-model-1', 'STOP', new TokenUsage(1000, 200, 30, 400, 1230));
    }

    /**
     * @return list<StructuredRequest>
     */
    public function requestsFor(string $stage): array
    {
        return array_values(array_filter($this->requests, static fn (StructuredRequest $r) => $stage === $r->stage));
    }
}
