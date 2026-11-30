<?php

namespace App\Dto\Analysis;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class Concept
{
    /**
     * @param list<int>      $pages
     * @param list<KeyFact>  $keyFacts
     * @param list<string>   $examples
     * @param list<string>   $relatedConceptIds
     */
    public function __construct(
        #[Assert\Regex('/^c\d+$/')]
        public string $id,
        #[Assert\NotBlank]
        #[Assert\Length(max: 255)]
        public string $name,
        #[Assert\Length(max: 4000)]
        public string $description,
        #[Assert\Choice(choices: ['essential', 'secondary'])]
        public string $importance,
        public array $pages,
        #[Assert\Valid]
        public array $keyFacts,
        public array $examples,
        public array $relatedConceptIds,
    ) {
    }
}
