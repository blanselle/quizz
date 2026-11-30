<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

#[ORM\Entity]
class Choice
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['quiz:read'])]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'choices')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private readonly Question $question,
        #[ORM\Column]
        private readonly int $position,
        #[ORM\Column(length: 500)]
        #[Groups(['quiz:read'])]
        private readonly string $text,
        #[ORM\Column]
        #[Groups(['quiz:read'])]
        private readonly bool $correct,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getQuestion(): Question
    {
        return $this->question;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function getText(): string
    {
        return $this->text;
    }

    public function isCorrect(): bool
    {
        return $this->correct;
    }
}
