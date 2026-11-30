<?php

namespace App\Exception;

use Symfony\Component\HttpKernel\Attribute\WithHttpStatus;

/**
 * The provider answered, but the answer does not satisfy our own validation.
 */
#[WithHttpStatus(502)]
final class AiInvalidOutputException extends AiException
{
    /**
     * @param list<string> $errors
     * @param mixed        $partial a usable but imperfect result: it is returned instead of failing
     *                              if the retry that was triggered by these errors fails in turn
     */
    public function __construct(string $message, public readonly array $errors = [], ?\Throwable $previous = null, public readonly mixed $partial = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
