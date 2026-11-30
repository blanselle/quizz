<?php

namespace App\Entity;

use App\Enum\ProviderFileStatus;
use App\Repository\ProviderFileRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A photo uploaded to an AI provider. It must always end up deleted.
 */
#[ORM\Entity(repositoryClass: ProviderFileRepository::class)]
#[ORM\Index(fields: ['status'])]
class ProviderFile
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(enumType: ProviderFileStatus::class, length: 20)]
    private ProviderFileStatus $status = ProviderFileStatus::Uploaded;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $deletedAt = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private readonly QuizGeneration $generation,
        #[ORM\Column(length: 50)]
        private readonly string $provider,
        #[ORM\Column(length: 255)]
        private readonly string $remoteName,
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        private readonly ?string $uri,
        #[ORM\Column(length: 50)]
        private readonly string $label,
        #[ORM\Column(length: 100)]
        private readonly string $mimeType,
        #[ORM\Column]
        private readonly int $sizeBytes,
        #[ORM\Column(length: 64)]
        private readonly string $sha256,
        #[ORM\Column(nullable: true)]
        private readonly ?\DateTimeImmutable $expiresAt,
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

    public function getProvider(): string
    {
        return $this->provider;
    }

    public function getRemoteName(): string
    {
        return $this->remoteName;
    }

    public function getUri(): ?string
    {
        return $this->uri;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function getMimeType(): string
    {
        return $this->mimeType;
    }

    public function getSizeBytes(): int
    {
        return $this->sizeBytes;
    }

    public function getSha256(): string
    {
        return $this->sha256;
    }

    public function getExpiresAt(): ?\DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function getStatus(): ProviderFileStatus
    {
        return $this->status;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getDeletedAt(): ?\DateTimeImmutable
    {
        return $this->deletedAt;
    }

    public function markDeleted(): void
    {
        $this->status = ProviderFileStatus::Deleted;
        $this->deletedAt = new \DateTimeImmutable();
    }

    public function markDeleteFailed(): void
    {
        $this->status = ProviderFileStatus::DeleteFailed;
    }
}
