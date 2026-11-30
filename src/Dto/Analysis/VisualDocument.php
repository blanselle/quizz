<?php

namespace App\Dto\Analysis;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class VisualDocument
{
    /**
     * @param list<string> $keyInformation
     */
    public function __construct(
        #[Assert\Regex('/^v\d+$/')]
        public string $id,
        #[Assert\Choice(choices: ['map', 'diagram', 'table', 'chart', 'illustration', 'other'])]
        public string $kind,
        #[Assert\Length(max: 255)]
        public string $title,
        public int $page,
        #[Assert\Length(max: 4000)]
        public string $description,
        public bool $dataComplete,
        #[Assert\Valid]
        public TableData $table,
        public array $keyInformation,
    ) {
    }
}
