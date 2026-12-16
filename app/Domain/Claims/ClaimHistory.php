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

    /**
     * Other claims of the same member discharged between `maxDays` days before this admission and
     * the admission day itself.
     *
     * @return Collection<int, Claim>
     */
    public function dischargedBefore(Claim $claim, int $maxDays): Collection
    {
        return Claim::query()
            ->whereKeyNot($claim->id)
            ->where('member_id', $claim->member_id)
            ->whereBetween('discharge_date', [
                $claim->admission_date->subDays($maxDays)->toDateString(),
                $claim->admission_date->toDateString(),
            ])
            ->orderBy('discharge_date')
            ->orderBy('id')
            ->get();
    }

    /**
     * Total amounts and lengths of stay of other claims with the same diagnosis and room class.
     *
     * @return Collection<int, array{total_amount: string, los: int}>
     */
    public function peers(Claim $claim): Collection
    {
        return Claim::query()
            ->whereKeyNot($claim->id)
            ->where('dx_code', $claim->dx_code)
            ->where('room_class', $claim->room_class)
            ->orderBy('id')
            ->get(['id', 'total_amount', 'admission_date', 'discharge_date'])
            ->map(fn (Claim $peer): array => [
                'total_amount' => $peer->total_amount,
                'los' => LengthOfStay::days($peer),
            ]);
    }
}
