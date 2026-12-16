<?php

declare(strict_types=1);

namespace App\Support\Exceptions;

final class StaleProposalException extends ApiException
{
    public function errorCode(): string
    {
        return 'STALE_PROPOSAL';
    }

    public function status(): int
    {
        return 409;
    }
}
