<?php

namespace App\Dto\Writing;

/**
 * The written questions after our own checks.
 */
final readonly class WrittenQuizReview
{
    /**
     * @param list<WrittenQuestion> $questions in plan order
     * @param list<string>          $notes     what was dropped or noticed, for the audit trail
     * @param list<string>          $warnings  messages meant for the user
     */
    public function __construct(
        public array $questions,
        public array $notes,
        public array $warnings,
    ) {
    }
}
