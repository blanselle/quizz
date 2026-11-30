<?php

namespace App\Dto\Plan;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class InventoryEntry
{
    /**
     * @param list<string> $questionIds
     */
    public function __construct(
        #[Assert\NotBlank]
        public string $sourceId,
        #[Assert\Choice(choices: ['essential', 'secondary'])]
        public string $importance,
        public array $questionIds,
    ) {
    }
}
