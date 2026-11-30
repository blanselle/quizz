<?php

namespace App\Exception;

use App\Dto\Ai\TokenUsage;
use Symfony\Component\HttpKernel\Attribute\WithHttpStatus;

#[WithHttpStatus(502)]
class AiException extends \RuntimeException
{
    /**
     * @param array<string, mixed>|null $raw the provider payload, when there was one: it is kept for audit even if unusable
     */
    public function __construct(
        string $message = '',
        int $code = 0,
        ?\Throwable $previous = null,
        public readonly ?array $raw = null,
        public readonly ?TokenUsage $usage = null,
        public readonly ?string $finishReason = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
