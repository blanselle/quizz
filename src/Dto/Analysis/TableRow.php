<?php

namespace App\Dto\Analysis;

final readonly class TableRow
{
    /**
     * @param list<string> $cells
     */
    public function __construct(
        public array $cells,
    ) {
    }
}
