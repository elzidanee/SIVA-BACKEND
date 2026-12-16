<?php

declare(strict_types=1);

namespace App\Domain\Claims;

use App\Enums\ClaimStatus;
use App\Enums\Lane;
use App\Models\Claim;
use Illuminate\Database\Eloquent\Builder;

/**
 * Lane A claims for batch release (PRD 9.4, 11.2): cleared, not sampled, not locked and below the
 * dual-approval threshold. Sampled claims are listed apart: they must be reviewed one by one.
 */
final class LaneABatch
{
    /**
     * @return Builder<Claim>
     */
    public function eligible(): Builder
    {
        return $this->clearedLaneA()
            ->where('sampled', false)
            ->where('total_amount', '<', (string) config('siva.thresholds.dual_approval'));
    }

    /**
     * @return Builder<Claim>
     */
    public function sampled(): Builder
    {
        return $this->clearedLaneA()->where('sampled', true);
    }

    /**
     * @return Builder<Claim>
     */
    private function clearedLaneA(): Builder
    {
        return Claim::query()
            ->where('lane', Lane::A)
            ->where('status', ClaimStatus::Cleared)
            ->whereNull('locked_at')
            ->orderBy('id');
    }
}
