<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use ApiPlatform\OpenApi\Model\RequestBody;
use App\Enum\GradeLevel;
use App\Repository\QuizRepository;
use App\State\GenerateQuizProcessor;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

#[ORM\Entity(repositoryClass: QuizRepository::class)]
#[ApiResource(
    operations: [
        new GetCollection(),
        new Get(security: 'object.getOwner() == user'),
        new Delete(security: 'object.getOwner() == user'),
        new Post(
            uriTemplate: '/quizzes',
            status: 201,
            inputFormats: ['multipart' => ['multipart/form-data']],
            openapi: new OpenApiOperation(
                summary: 'Generates a quiz from photos of a lesson.',
                description: 'Sends 1 to 10 photos (field "photos[]") and the school year of the lesson (field "gradeLevel", required) through the 3-stage pipeline: lesson analysis, quiz plan, questions. The grade level sets the language of the questions. The photos are not kept.',
                requestBody: new RequestBody(
                    content: new \ArrayObject([
                        'multipart/form-data' => [
                            'schema' => [
                                'type' => 'object',
                                'required' => ['photos', 'gradeLevel'],
                                'properties' => [
                                    'photos' => [
                                        'type' => 'array',
                                        'items' => ['type' => 'string', 'format' => 'binary'],
                                    ],
                                    'gradeLevel' => [
                                        'type' => 'string',
                                        'enum' => GradeLevel::VALUES,
                                        'example' => 'cm2',
                                        'description' => 'School year of the lesson. It sets the vocabulary and the length of the questions.',
                                    ],
                                ],
                            ],
                        ],
                    ]),
                ),
            ),
            read: false,
            deserialize: false,
            validate: false,
            processor: GenerateQuizProcessor::class,
        ),
    ],
    normalizationContext: ['groups' => ['quiz:read']],
    order: ['createdAt' => 'DESC', 'id' => 'DESC'],
)]
class Quiz
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['quiz:read'])]
    private ?int $id = null;

    /** @var Collection<int, Question> */
    #[ORM\OneToMany(targetEntity: Question::class, mappedBy: 'quiz', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    #[Groups(['quiz:read'])]
    private Collection $questions;

    #[ORM\Column]
    #[Groups(['quiz:read'])]
    private \DateTimeImmutable $createdAt;

    /**
     * Things the user should know: topics that could not be turned into questions, unreadable parts...
     *
     * @param list<array{code: string, message: string}> $warnings
     */
    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private readonly User $owner,
        #[ORM\OneToOne]
        #[ORM\JoinColumn(onDelete: 'SET NULL')]
        private readonly ?QuizGeneration $generation,
        #[ORM\Column(enumType: GradeLevel::class, length: 10)]
        #[Groups(['quiz:read'])]
        private readonly GradeLevel $gradeLevel,
        #[ORM\Column(length: 255)]
        #[Groups(['quiz:read'])]
        private readonly string $title,
        #[ORM\Column(length: 255)]
        #[Groups(['quiz:read'])]
        private readonly string $subject,
        #[ORM\Column(type: Types::JSON)]
        #[Groups(['quiz:read'])]
        private readonly array $warnings = [],
    ) {
        $this->questions = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOwner(): User
    {
        return $this->owner;
    }

    public function getGeneration(): ?QuizGeneration
    {
        return $this->generation;
    }

    public function getGradeLevel(): GradeLevel
    {
        return $this->gradeLevel;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getSubject(): string
    {
        return $this->subject;
    }

    public function getWarnings(): array
    {
        return $this->warnings;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /** @return Collection<int, Question> */
    public function getQuestions(): Collection
    {
        return $this->questions;
    }

    /**
     * @param list<string>                                 $sourceIds
     * @param list<array{sourceId: string, quote: string}> $evidence
     */
    public function addQuestion(string $planId, string $text, string $explanation, string $evaluationType, array $sourceIds, array $evidence): Question
    {
        $question = new Question($this, $this->questions->count() + 1, $planId, $text, $explanation, $evaluationType, $sourceIds, $evidence);
        $this->questions->add($question);

        return $question;
    }
}
