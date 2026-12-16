<?php

declare(strict_types=1);

namespace App\Support\Exceptions;

final class ProposalExpiredException extends ApiException
{
    public function errorCode(): string
    {
        return 'EXPIRED';
    }

    public function status(): int
    {
        return 410;
    }
}
