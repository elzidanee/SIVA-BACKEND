<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\Claim;
use App\Support\Exceptions\ClaimLockedException;
use Illuminate\Database\Eloquent\Model;

/**
 * Rejects creating, changing or deleting a child row of a locked claim (PRD 8.3).
 *
 * @mixin Model
 */
trait GuardsLockedClaim
{
    protected static function bootGuardsLockedClaim(): void
    {
        $guard = static function (Model $child): void {
            $claimId = $child->getAttribute('claim_id');
            $isLocked = Claim::query()->whereKey($claimId)->whereNotNull('locked_at')->exists();

            if ($isLocked) {
                throw ClaimLockedException::forClaim((int) $claimId);
            }
        };

        static::saving($guard);
        static::deleting($guard);
    }
}
