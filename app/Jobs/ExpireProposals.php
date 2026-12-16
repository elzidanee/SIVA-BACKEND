<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Approval\AuditLog;
use App\Enums\ClarificationStatus;
use App\Enums\ProposalKind;
use App\Enums\ProposalStatus;
use App\Models\ClarificationRequest;
use App\Models\Proposal;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/**
 * Scheduled every minute (PRD 15): marks open proposals past `expires_at` as expired. An expired
 * clarification is handled like a declined one, so its agent run continues without it.
 */
final class ExpireProposals implements ShouldQueue
{
    use Queueable;

    public function handle(AuditLog $auditLog): void
    {
        $expiredIds = Proposal::query()
            ->where('status', ProposalStatus::Proposed)
            ->where('expires_at', '<', CarbonImmutable::now('UTC'))
            ->orderBy('id')
            ->pluck('id');

        foreach ($expiredIds as $proposalId) {
            DB::transaction(function () use ($proposalId, $auditLog): void {
                $proposal = Proposal::query()->whereKey($proposalId)->lockForUpdate()->first();

                if ($proposal === null || $proposal->status !== ProposalStatus::Proposed) {
                    return;
                }

                $proposal->update(['status' => ProposalStatus::Expired]);
                $auditLog->append('proposal.expired', 'system', null, 'proposal', $proposal->id, [
                    'claim_id' => $proposal->claim_id,
                    'kind' => $proposal->kind->value,
                ]);

                if ($proposal->kind !== ProposalKind::Clarification) {
                    return;
                }

                ClarificationRequest::query()->where('proposal_id', $proposal->id)
                    ->where('status', ClarificationStatus::Proposed)
                    ->update(['status' => ClarificationStatus::Expired, 'updated_at' => now()]);

                if ($proposal->created_by_type === 'agent' && $proposal->created_by_id !== null) {
                    ResumeAgentRun::dispatch((int) $proposal->created_by_id)->afterCommit();
                }
            });
        }
    }
}
