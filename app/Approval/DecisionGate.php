<?php

declare(strict_types=1);

namespace App\Approval;

use App\Enums\ClaimStatus;
use App\Enums\ClarificationStatus;
use App\Enums\DecisionAction;
use App\Enums\ProposalKind;
use App\Enums\ProposalStatus;
use App\Jobs\ResumeAgentRun;
use App\Jobs\SendClarification;
use App\Models\Approval;
use App\Models\Claim;
use App\Models\ClarificationRequest;
use App\Models\Decision;
use App\Models\Proposal;
use App\Support\CanonicalJson;
use App\Support\Exceptions\ClaimLockedException;
use App\Support\Exceptions\ProposalNotOpenException;
use App\Support\Exceptions\TamperedException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Executes approved proposals (PRD 11.3 step 7). The only class that writes `decisions`.
 * Verifies the payload hash and every approval signature, refuses locked claims, then records the
 * decision and locks the claim in one transaction.
 */
final class DecisionGate
{
    public function __construct(
        private readonly ApprovalRecorder $approvals,
        private readonly AuditLog $auditLog,
    ) {}

    public function execute(Proposal $proposal): ApprovalResult
    {
        try {
            return DB::transaction(fn (): ApprovalResult => $this->executeLocked($proposal->id));
        } catch (TamperedException $exception) {
            $this->auditLog->append('decision.tampered', 'system', null, 'proposal', $proposal->id, [
                'reason' => $exception->getMessage(),
            ]);

            throw $exception;
        }
    }

    private function executeLocked(int $proposalId): ApprovalResult
    {
        /** @var Proposal $proposal */
        $proposal = Proposal::query()->whereKey($proposalId)->lockForUpdate()->firstOrFail();

        if ($proposal->status !== ProposalStatus::Proposed) {
            throw new ProposalNotOpenException("Proposal #{$proposal->id} sudah tidak terbuka.");
        }

        if (! hash_equals($proposal->payload_hash, CanonicalJson::hash($proposal->payload))) {
            throw new TamperedException("Isi proposal #{$proposal->id} tidak cocok dengan hash-nya.");
        }

        $approvals = $proposal->approvals()->orderBy('id')->get();

        if ($approvals->isEmpty()) {
            throw new LogicException("Proposal #{$proposal->id} belum memiliki persetujuan.");
        }

        foreach ($approvals as $approval) {
            if (! $this->approvals->isAuthentic($approval, $proposal)) {
                throw new TamperedException("Persetujuan #{$approval->id} tidak valid atau telah diubah.");
            }
        }

        if ($proposal->kind === ProposalKind::Clarification) {
            return $this->executeClarification($proposal, $approvals->last());
        }

        if ($proposal->kind !== ProposalKind::Decision) {
            throw new LogicException("Eksekusi proposal jenis {$proposal->kind->value} belum tersedia.");
        }

        $finalApproval = $approvals->last();
        $action = DecisionAction::from($finalApproval->action);

        /** @var Claim $claim */
        $claim = Claim::query()->whereKey($proposal->claim_id)->lockForUpdate()->firstOrFail();

        if ($claim->isLocked()) {
            throw ClaimLockedException::forClaim($claim->id);
        }

        $now = CarbonImmutable::now('UTC');

        $decision = Decision::query()->create([
            'claim_id' => $claim->id,
            'claim_version' => (int) $proposal->payload['claim_version'],
            'proposal_id' => $proposal->id,
            'action' => $action,
            'reason_code' => $finalApproval->reason_code,
            'reason_text' => $finalApproval->reason_text,
            'decided_at' => $now,
        ]);

        $claim->transitionTo(ClaimStatus::fromDecision($action));
        $claim->locked_at = $now;
        $claim->save();

        $proposal->status = ProposalStatus::Executed;
        $proposal->save();

        $this->auditLog->append('decision.executed', 'user', $finalApproval->approver_id, 'claim', $claim->id, [
            'decision_id' => $decision->id,
            'proposal_id' => $proposal->id,
            'action' => $action->value,
            'claim_version' => $decision->claim_version,
            'suggested_action' => $proposal->suggested_action?->value,
        ]);

        return new ApprovalResult($proposal, $decision, $claim);
    }

    /**
     * Clarification (PRD 11.3 butir 7): approved → executed and sent to the hospital by
     * SendClarification; rejected → declined, and the agent continues without it (D-018).
     * No decision is written.
     */
    private function executeClarification(Proposal $proposal, Approval $approval): ApprovalResult
    {
        /** @var ClarificationRequest $request */
        $request = ClarificationRequest::query()->where('proposal_id', $proposal->id)->lockForUpdate()->firstOrFail();
        $approved = $approval->action === 'approve';

        $proposal->status = $approved ? ProposalStatus::Executed : ProposalStatus::Declined;
        $proposal->save();

        $request->status = $approved ? ClarificationStatus::Approved : ClarificationStatus::Expired;
        $request->save();

        $this->auditLog->append($approved ? 'clarification.approved' : 'clarification.declined', 'user', $approval->approver_id, 'claim', $proposal->claim_id, [
            'proposal_id' => $proposal->id,
            'clarification_request_id' => $request->id,
            'doc_types' => $request->doc_types,
        ]);

        if ($approved) {
            SendClarification::dispatch($proposal->id)->afterCommit();
        } elseif ($proposal->created_by_type === 'agent' && $proposal->created_by_id !== null) {
            ResumeAgentRun::dispatch((int) $proposal->created_by_id)->afterCommit();
        }

        return new ApprovalResult($proposal, null, Claim::query()->findOrFail($proposal->claim_id));
    }
}
