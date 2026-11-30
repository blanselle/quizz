<?php

namespace App\Exception;

use Symfony\Component\HttpKernel\Attribute\WithHttpStatus;

#[WithHttpStatus(503, headers: ['Retry-After' => '60'])]
final class AiQuotaExceededException extends AiException
{
}
