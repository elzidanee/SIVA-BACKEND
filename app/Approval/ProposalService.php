<?php

declare(strict_types=1);

namespace App\Approval;

use App\Domain\Claims\ClaimAssessor;
use App\Domain\Claims\EvidenceHasher;
use App\Enums\ClarificationStatus;
use App\Enums\DecisionAction;
use App\Enums\DocType;
use App\Enums\ProposalKind;
use App\Enums\ProposalStatus;
use App\Enums\ReasonCode;
use App\Models\Claim;
use App\Models\ClarificationRequest;
use App\Models\Proposal;
use App\Models\User;
use App\Support\CanonicalJson;
use App\Support\Exceptions\ApiException;
use App\Support\Exceptions\ClaimLockedException;
use App\Support\Exceptions\ProposalExpiredException;
use App\Support\Exceptions\ProposalNotOpenException;
use App\Support\Exceptions\StaleProposalException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates proposals and records human approvals (PRD 11.2, 11.3). Proposal payloads never change;
 * a newer proposal of the same kind supersedes the open one.
 */
final class ProposalService
{
    public function __construct(
        private readonly ClaimAssessor $assessor,
        private readonly EvidenceHasher $evidenceHasher,
        private readonly ApprovalRecorder $approvals,
        private readonly DecisionGate $gate,
        private readonly AuditLog $auditLog,
    ) {}

    /**
     * A decision proposal bound to the claim's current version and evidence (PRD 11.2).
     */
    public function proposeDecision(
        Claim $claim,
        int $memoId,
        string $createdByType,
        ?int $createdById,
        ?DecisionAction $forcedAction = null,
    ): Proposal {
        return DB::transaction(function () use ($claim, $memoId, $createdByType, $createdById, $forcedAction): Proposal {
            $assessment = $this->assessor->recalculate($claim);
            $claim->refresh();
            $suggestedAction = $forcedAction ?? $assessment->suggestedAction;

            $this->supersedeOpen($claim, ProposalKind::Decision);

            $payload = [
                'claim_id' => $claim->id,
                'claim_version' => $claim->version,
                'evidence_hash' => $assessment->evidenceHash,
                'memo_id' => $memoId,
                'finding_ids' => $assessment->findingIds,
                'suggested_action' => $suggestedAction->value,
            ];

            $proposal = Proposal::query()->create([
                'claim_id' => $claim->id,
                'kind' => ProposalKind::Decision,
                'claim_version' => $claim->version,
                'payload' => $payload,
                'payload_hash' => CanonicalJson::hash($payload),
                'suggested_action' => $suggestedAction,
                'status' => ProposalStatus::Proposed,
                'expires_at' => CarbonImmutable::now('UTC')->addMinutes((int) config('siva.proposal_ttl_minutes')),
                'created_by_type' => $createdByType,
                'created_by_id' => $createdById,
            ]);

            $this->auditLog->append('proposal.created', $createdByType, $createdById, 'proposal', $proposal->id, [
                'claim_id' => $claim->id,
                'kind' => ProposalKind::Decision->value,
                'payload_hash' => $proposal->payload_hash,
                'suggested_action' => $suggestedAction->value,
            ]);

            return $proposal;
        });
    }

    /**
     * A clarification proposal (PRD 10.6, 11.2) with its clarification request in status `proposed`.
     * Nothing is sent to the hospital until a person approves it.
     *
     * @param  list<DocType>  $docTypes
     */
    public function proposeClarification(
        Claim $claim,
        array $docTypes,
        string $messageDraft,
        string $createdByType,
        ?int $createdById,
    ): Proposal {
        return DB::transaction(function () use ($claim, $docTypes, $messageDraft, $createdByType, $createdById): Proposal {
            $assessment = $this->assessor->recalculate($claim);
            $claim->refresh();
            $docTypeValues = array_map(fn (DocType $type): string => $type->value, $docTypes);

            $this->supersedeOpen($claim, ProposalKind::Clarification);

            $payload = [
                'claim_id' => $claim->id,
                'claim_version' => $claim->version,
                'evidence_hash' => $assessment->evidenceHash,
                'doc_types' => $docTypeValues,
                'message_draft' => $messageDraft,
            ];

            $proposal = Proposal::query()->create([
                'claim_id' => $claim->id,
                'kind' => ProposalKind::Clarification,
                'claim_version' => $claim->version,
                'payload' => $payload,
                'payload_hash' => CanonicalJson::hash($payload),
                'suggested_action' => null,
                'status' => ProposalStatus::Proposed,
                'expires_at' => CarbonImmutable::now('UTC')->addMinutes((int) config('siva.proposal_ttl_minutes')),
                'created_by_type' => $createdByType,
                'created_by_id' => $createdById,
            ]);

            ClarificationRequest::query()->create([
                'proposal_id' => $proposal->id,
                'claim_id' => $claim->id,
                'doc_types' => $docTypeValues,
                'message_draft' => $messageDraft,
                'status' => ClarificationStatus::Proposed,
            ]);

            $this->auditLog->append('proposal.created', $createdByType, $createdById, 'proposal', $proposal->id, [
                'claim_id' => $claim->id,
                'kind' => ProposalKind::Clarification->value,
                'payload_hash' => $proposal->payload_hash,
                'doc_types' => $docTypeValues,
            ]);

            return $proposal;
        });
    }

    /**
     * Records a signed approval and executes the proposal through the DecisionGate (PRD 11.3).
     *
     * @throws ApiException|ValidationException
     */
    public function approve(Proposal $proposal, User $approver, string $action, ?ReasonCode $reasonCode, ?string $reasonText): ApprovalResult
    {
        $failure = null;

        $proposal = DB::transaction(function () use ($proposal, $approver, $action, $reasonCode, $reasonText, &$failure): Proposal {
            /** @var Proposal $locked */
            $locked = Proposal::query()->whereKey($proposal->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== ProposalStatus::Proposed) {
                throw new ProposalNotOpenException("Proposal #{$locked->id} sudah tidak terbuka (status {$locked->status->value}).");
            }

            if ($locked->expires_at->isPast()) {
                $locked->update(['status' => ProposalStatus::Expired]);
                $failure = new ProposalExpiredException("Proposal #{$locked->id} sudah kedaluwarsa.");

                return $locked;
            }

            /** @var Claim $claim */
            $claim = Claim::query()->whereKey($locked->claim_id)->lockForUpdate()->firstOrFail();

            if ($claim->isLocked()) {
                throw ClaimLockedException::forClaim($claim->id);
            }

            if (! $this->matchesCurrentEvidence($locked, $claim)) {
                $locked->update(['status' => ProposalStatus::Superseded]);
                $failure = new StaleProposalException("Klaim #{$claim->id} sudah berubah sejak proposal #{$locked->id} dibuat.");

                return $locked;
            }

            $this->validateAction($locked, $action, $reasonCode, $reasonText);

            $approval = $this->approvals->record($locked, $approver, $action, $reasonCode, $reasonText);

            $this->auditLog->append('approval.recorded', 'user', $approver->id, 'proposal', $locked->id, [
                'approval_id' => $approval->id,
                'action' => $action,
                'approver_role' => $approver->role->value,
                'approval_hash' => $approval->approval_hash,
            ]);

            return $locked;
        });

        if ($failure !== null) {
            throw $failure;
        }

        return $this->gate->execute($proposal);
    }

    private function matchesCurrentEvidence(Proposal $proposal, Claim $claim): bool
    {
        return (int) ($proposal->payload['claim_version'] ?? 0) === $claim->version
            && hash_equals((string) ($proposal->payload['evidence_hash'] ?? ''), $this->evidenceHasher->hash($claim));
    }

    /**
     * @throws ValidationException
     */
    private function validateAction(Proposal $proposal, string $action, ?ReasonCode $reasonCode, ?string $reasonText): void
    {
        $allowed = match ($proposal->kind) {
            ProposalKind::Decision => ['release', 'hold', 'reject'],
            ProposalKind::BatchRelease => ['release'],
            ProposalKind::Clarification => ['approve', 'reject'],
        };

        if (! in_array($action, $allowed, true)) {
            throw ValidationException::withMessages([
                'action' => ['Aksi untuk proposal jenis '.$proposal->kind->value.' harus salah satu dari: '.implode(', ', $allowed).'.'],
            ]);
        }

        $needsReason = $proposal->kind !== ProposalKind::Clarification && $action === DecisionAction::Reject->value;

        if ($needsReason && ($reasonCode === null || mb_strlen(trim((string) $reasonText)) < 10)) {
            throw ValidationException::withMessages([
                'reason_text' => ['Keputusan reject wajib menyertakan reason_code dan reason_text minimal 10 karakter.'],
            ]);
        }
    }

    private function supersedeOpen(Claim $claim, ProposalKind $kind): void
    {
        Proposal::query()
            ->where('claim_id', $claim->id)
            ->where('kind', $kind)
            ->where('status', ProposalStatus::Proposed)
            ->update(['status' => ProposalStatus::Superseded, 'updated_at' => now()]);
    }
}
