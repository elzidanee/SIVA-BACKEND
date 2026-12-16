<?php

declare(strict_types=1);

namespace App\Support\Exceptions;

final class ClaimLockedException extends ApiException
{
    public static function forClaim(int $claimId): self
    {
        return new self("Klaim #{$claimId} sudah terkunci dan tidak dapat diubah.");
    }

    public function errorCode(): string
    {
        return 'CLAIM_LOCKED';
    }

    public function status(): int
    {
        return 409;
    }
}
