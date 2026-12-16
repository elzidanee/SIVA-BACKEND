<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Approval\AuditLog;
use App\Enums\ClaimStatus;
use App\Enums\ClarificationStatus;
use App\Enums\DocStatus;
use App\Enums\RunStatus;
use App\Models\AgentRun;
use App\Models\Claim;
use App\Models\ClaimDocument;
use App\Models\ClarificationRequest;
use App\Models\Proposal;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/**
 * Sends an approved clarification to the (simulated) hospital (PRD 10.6 butir 2): the request is
 * marked sent, its documents requested, run and claim wait for the reply, and the simulator is
 * scheduled after SIM_DELAY_SECONDS.
 */
final class SendClarification implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public function __construct(public readonly int $proposalId) {}

    public function uniqueId(): string
    {
        return (string) $this->proposalId;
    }

    public function handle(AuditLog $auditLog): void
    {
        DB::transaction(function () use ($auditLog): void {
            $request = ClarificationRequest::query()->where('proposal_id', $this->proposalId)->lockForUpdate()->first();

            if ($request === null || $request->status !== ClarificationStatus::Approved) {
                return;
            }

            /** @var Claim $claim */
            $claim = Claim::query()->whereKey($request->claim_id)->lockForUpdate()->firstOrFail();
            $proposal = Proposal::query()->findOrFail($this->proposalId);

            $request->forceFill(['status' => ClarificationStatus::Sent, 'sent_at' => CarbonImmutable::now('UTC')])->save();

            ClaimDocument::query()
                ->where('claim_id', $claim->id)
                ->whereIn('type', $request->doc_types)
                ->where('status', '!=', DocStatus::Received)
                ->update(['status' => DocStatus::Requested, 'updated_at' => now()]);

            $claim->transitionTo(ClaimStatus::WaitingClarification);
            $claim->save();

            if ($proposal->created_by_type === 'agent' && $proposal->created_by_id !== null) {
                AgentRun::query()->whereKey($proposal->created_by_id)
                    ->where('status', RunStatus::WaitingApproval)
                    ->update(['status' => RunStatus::WaitingClarification, 'updated_at' => now()]);
            }

            $auditLog->append('clarification.sent', 'system', null, 'claim', $claim->id, [
                'clarification_request_id' => $request->id,
                'proposal_id' => $proposal->id,
                'doc_types' => $request->doc_types,
            ]);

            SimulateHospitalResponse::dispatch($request->id)
                ->delay((int) config('siva.simulator.delay_seconds'))
                ->afterCommit();
        });
    }
}
