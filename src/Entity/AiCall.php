<?php

namespace App\Entity;

use App\Repository\AiCallRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * One request to the AI provider, with its raw answer and what it consumed.
 */
#[ORM\Entity(repositoryClass: AiCallRepository::class)]
#[ORM\Index(fields: ['generation'])]
class AiCall
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $finishReason = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $modelVersion = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $errorMessage = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $prompt = null;

    /** The provider payload exactly as received. */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $response = null;

    /** The JSON document the model produced. */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $output = null;

    #[ORM\Column]
    private int $promptTokens = 0;

    #[ORM\Column]
    private int $completionTokens = 0;

    #[ORM\Column]
    private int $thoughtTokens = 0;

    #[ORM\Column]
    private int $imageTokens = 0;

    #[ORM\Column]
    private int $totalTokens = 0;

    #[ORM\Column(nullable: true)]
    private ?int $durationMs = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private readonly QuizGeneration $generation,
        #[ORM\Column(length: 20)]
        private readonly string $stage,
        #[ORM\Column]
        private readonly int $attempt,
        #[ORM\Column(length: 50)]
        private readonly string $provider,
        #[ORM\Column(length: 100)]
        private readonly string $model,
        #[ORM\Column(length: 100)]
        private readonly string $promptVersion,
    ) {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getGeneration(): QuizGeneration
    {
        return $this->generation;
    }

    public function getStage(): string
    {
        return $this->stage;
    }

    public function getAttempt(): int
    {
        return $this->attempt;
    }

    public function getProvider(): string
    {
        return $this->provider;
    }

    public function getModel(): string
    {
        return $this->model;
    }

    public function getPromptVersion(): string
    {
        return $this->promptVersion;
    }

    public function getModelVersion(): ?string
    {
        return $this->modelVersion;
    }

    public function getFinishReason(): ?string
    {
        return $this->finishReason;
    }

    public function getErrorMessage(): ?string
    {
        return $this->errorMessage;
    }

    public function isSuccessful(): bool
    {
        return null === $this->errorMessage;
    }

    public function getPrompt(): ?string
    {
        return $this->prompt;
    }

    public function setPrompt(string $prompt): void
    {
        $this->prompt = $prompt;
    }

    public function getResponse(): ?array
    {
        return $this->response;
    }

    public function getOutput(): ?array
    {
        return $this->output;
    }

    public function getTotalTokens(): int
    {
        return $this->totalTokens;
    }

    public function getPromptTokens(): int
    {
        return $this->promptTokens;
    }

    public function getCompletionTokens(): int
    {
        return $this->completionTokens;
    }

    public function getThoughtTokens(): int
    {
        return $this->thoughtTokens;
    }

    public function getImageTokens(): int
    {
        return $this->imageTokens;
    }

    public function getDurationMs(): ?int
    {
        return $this->durationMs;
    }

    public function recordResponse(array $response, array $output, string $modelVersion, ?string $finishReason, int $promptTokens, int $completionTokens, int $thoughtTokens, int $imageTokens, int $totalTokens): void
    {
        $this->response = $response;
        $this->output = $output;
        $this->modelVersion = mb_substr($modelVersion, 0, 100);
        $this->finishReason = $finishReason;
        $this->promptTokens = $promptTokens;
        $this->completionTokens = $completionTokens;
        $this->thoughtTokens = $thoughtTokens;
        $this->imageTokens = $imageTokens;
        $this->totalTokens = $totalTokens;
    }

    public function recordError(string $message): void
    {
        $this->errorMessage = mb_substr($message, 0, 2000);
    }

    public function finish(int $durationMs): void
    {
        $this->durationMs = $durationMs;
    }
}
