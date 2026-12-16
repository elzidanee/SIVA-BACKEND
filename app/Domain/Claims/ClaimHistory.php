<?php

declare(strict_types=1);

namespace App\Domain\Claims;

use App\Models\Claim;
use Illuminate\Support\Collection;

/**
 * Read-only queries over other claims, for rules that compare a claim with history (PRD 9.1).
 */
final class ClaimHistory
{
    /**
     * Other claims of the same member, provider and diagnosis admitted within `maxDays` days.
     *
     * @return Collection<int, Claim>
     */
    public function sameEpisodeCandidates(Claim $claim, int $maxDays): Collection
    {
        return Claim::query()
            ->whereKeyNot($claim->id)
            ->where('member_id', $claim->member_id)
            ->where('provider_id', $claim->provider_id)
            ->where('dx_code', $claim->dx_code)
            ->whereBetween('admission_date', [
                $claim->admission_date->subDays($maxDays)->toDateString(),
                $claim->admission_date->addDays($maxDays)->toDateString(),
            ])
            ->orderBy('id')
            ->get();
    }
}
