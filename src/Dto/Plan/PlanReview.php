<?php

namespace App\Dto\Plan;

/**
 * The plan after our own checks: what the model proposed, minus what cannot be trusted.
 */
final readonly class PlanReview
{
    /**
     * @param list<string> $notes   what was removed or adjusted, for the audit trail
     * @param list<string> $warnings messages meant for the user
     */
    public function __construct(
        public QuizPlan $plan,
        public array $notes,
        public array $warnings,
    ) {
    }
}
