<?php

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

#[ORM\Entity]
class Question
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['quiz:read'])]
    private ?int $id = null;

    /** @var Collection<int, Choice> */
    #[ORM\OneToMany(targetEntity: Choice::class, mappedBy: 'question', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    #[Groups(['quiz:read'])]
    private Collection $choices;

    /**
     * @param list<string>                         $sourceIds
     * @param list<array{sourceId: string, quote: string}> $evidence
     */
    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'questions')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private readonly Quiz $quiz,
        #[ORM\Column]
        #[Groups(['quiz:read'])]
        private readonly int $position,
        #[ORM\Column(length: 20)]
        private readonly string $planId,
        #[ORM\Column(type: Types::TEXT)]
        #[Groups(['quiz:read'])]
        private readonly string $text,
        #[ORM\Column(type: Types::TEXT)]
        #[Groups(['quiz:read'])]
        private readonly string $explanation,
        #[ORM\Column(length: 30)]
        #[Groups(['quiz:read'])]
        private readonly string $evaluationType,
        #[ORM\Column(type: Types::JSON)]
        private readonly array $sourceIds,
        #[ORM\Column(type: Types::JSON)]
        private readonly array $evidence,
    ) {
        $this->choices = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getQuiz(): Quiz
    {
        return $this->quiz;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function getPlanId(): string
    {
        return $this->planId;
    }

    public function getText(): string
    {
        return $this->text;
    }

    public function getExplanation(): string
    {
        return $this->explanation;
    }

    public function getEvaluationType(): string
    {
        return $this->evaluationType;
    }

    /** @return list<string> */
    public function getSourceIds(): array
    {
        return $this->sourceIds;
    }

    public function getEvidence(): array
    {
        return $this->evidence;
    }

    /** @return Collection<int, Choice> */
    public function getChoices(): Collection
    {
        return $this->choices;
    }

    public function addChoice(string $text, bool $correct): Choice
    {
        $choice = new Choice($this, $this->choices->count() + 1, $text, $correct);
        $this->choices->add($choice);

        return $choice;
    }
}
