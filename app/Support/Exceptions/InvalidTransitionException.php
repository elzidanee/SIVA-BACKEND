<?php

declare(strict_types=1);

namespace App\Support\Exceptions;

use App\Enums\ClaimStatus;

final class InvalidTransitionException extends ApiException
{
    public static function forClaim(int $claimId, ClaimStatus $from, ClaimStatus $to): self
    {
        return new self("Klaim #{$claimId} tidak dapat berpindah dari status {$from->value} ke {$to->value}.");
    }

    public function errorCode(): string
    {
        return 'INVALID_TRANSITION';
    }

    public function status(): int
    {
        return 409;
    }
}
