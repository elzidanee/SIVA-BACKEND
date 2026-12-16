<?php

declare(strict_types=1);

namespace App\Support\Exceptions;

final class ProposalNotOpenException extends ApiException
{
    public function errorCode(): string
    {
        return 'PROPOSAL_NOT_OPEN';
    }

    public function status(): int
    {
        return 409;
    }
}
