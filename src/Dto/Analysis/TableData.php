<?php

namespace App\Dto\Analysis;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class TableData
{
    /**
     * @param list<string>   $headers
     * @param list<TableRow> $rows
     */
    public function __construct(
        public array $headers,
        #[Assert\Valid]
        public array $rows,
    ) {
    }
}
