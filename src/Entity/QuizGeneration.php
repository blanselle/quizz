<?php

namespace App\Entity;

use App\Enum\GenerationStatus;
use App\Enum\GradeLevel;
use App\Repository\QuizGenerationRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * One run of the 3-stage pipeline, kept for audit: what was analysed, planned and what it cost.
 */
#[ORM\Entity(repositoryClass: QuizGenerationRepository::class)]
class QuizGeneration
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $owner;

    #[ORM\Column(enumType: GenerationStatus::class, length: 20)]
    private GenerationStatus $status = GenerationStatus::Running;

    #[ORM\Column(length: 20, nullable: true)]
    private ?string $failedStage = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $errorMessage = null;

    #[ORM\Column(length: 50)]
    private string $provider;

    #[ORM\Column(enumType: GradeLevel::class, length: 10)]
    private GradeLevel $gradeLevel;

    /** Metadata about the uploaded photos; the photos themselves are never kept. */
    #[ORM\Column(type: Types::JSON)]
    private array $images = [];

    /** The validated lesson analysis (stage 1). */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $lesson = null;

    /** The validated quiz plan (stage 2). */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $plan = null;

    #[ORM\Column(type: Types::JSON)]
    private array $warnings = [];

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $finishedAt = null;

    public function __construct(User $owner, string $provider, GradeLevel $gradeLevel)
    {
        $this->owner = $owner;
        $this->provider = $provider;
        $this->gradeLevel = $gradeLevel;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getGradeLevel(): GradeLevel
    {
        return $this->gradeLevel;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOwner(): User
    {
        return $this->owner;
    }

    public function getStatus(): GenerationStatus
    {
        return $this->status;
    }

    public function getFailedStage(): ?string
    {
        return $this->failedStage;
    }

    public function getErrorMessage(): ?string
    {
        return $this->errorMessage;
    }

    public function getProvider(): string
    {
        return $this->provider;
    }

    public function getImages(): array
    {
        return $this->images;
    }

    public function setImages(array $images): void
    {
        $this->images = $images;
    }

    public function getLesson(): ?array
    {
        return $this->lesson;
    }

    public function setLesson(array $lesson): void
    {
        $this->lesson = $lesson;
    }

    public function getPlan(): ?array
    {
        return $this->plan;
    }

    public function setPlan(array $plan): void
    {
        $this->plan = $plan;
    }

    public function getWarnings(): array
    {
        return $this->warnings;
    }

    public function setWarnings(array $warnings): void
    {
        $this->warnings = $warnings;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getFinishedAt(): ?\DateTimeImmutable
    {
        return $this->finishedAt;
    }

    public function complete(): void
    {
        $this->status = GenerationStatus::Completed;
        $this->finishedAt = new \DateTimeImmutable();
    }

    public function fail(string $stage, string $message): void
    {
        $this->status = GenerationStatus::Failed;
        $this->failedStage = $stage;
        $this->errorMessage = mb_substr($message, 0, 2000);
        $this->finishedAt = new \DateTimeImmutable();
    }
}
