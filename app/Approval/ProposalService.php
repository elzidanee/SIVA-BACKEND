<?php

declare(strict_types=1);

namespace App\Approval;

use App\Domain\Claims\ClaimAssessor;
use App\Domain\Claims\EvidenceHasher;
use App\Domain\Claims\LaneABatch;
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
use App\Support\IsoTime;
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
        private readonly DualApprovalPolicy $dualApproval,
        private readonly LaneABatch $laneABatch,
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
        $pending = null;

        $proposal = DB::transaction(function () use ($proposal, $approver, $action, $reasonCode, $reasonText, &$failure, &$pending): Proposal {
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

            $claim = null;

            if ($locked->kind === ProposalKind::BatchRelease) {
                if (! $this->batchStillMatches($locked)) {
                    $locked->update(['status' => ProposalStatus::Superseded]);
                    $failure = new StaleProposalException("Ada klaim dalam batch #{$locked->id} yang sudah berubah sejak proposal dibuat.");

                    return $locked;
                }
            } else {
                /** @var Claim $claim */
                $claim = Claim::query()->whereKey($locked->claim_id)->lockForUpdate()->firstOrFail();

                if ($claim->isLocked()) {
                    throw ClaimLockedException::forClaim($claim->id);
                }

                if (! $this->matchesCurrentEvidence($locked->payload, $claim)) {
                    $locked->update(['status' => ProposalStatus::Superseded]);
                    $failure = new StaleProposalException("Klaim #{$claim->id} sudah berubah sejak proposal #{$locked->id} dibuat.");

                    return $locked;
                }
            }

            $this->validateAction($locked, $action, $reasonCode, $reasonText);

            $needsDualApproval = $claim !== null && $this->dualApproval->applies($locked, $claim, $action);

            if ($needsDualApproval) {
                $this->dualApproval->assertCanApprove($locked, $approver);
            }

            $approval = $this->approvals->record($locked, $approver, $action, $reasonCode, $reasonText);

            $this->auditLog->append('approval.recorded', 'user', $approver->id, 'proposal', $locked->id, [
                'approval_id' => $approval->id,
                'action' => $action,
                'approver_role' => $approver->role->value,
                'approval_hash' => $approval->approval_hash,
            ]);

            if ($needsDualApproval && ! $this->dualApproval->isSatisfied($locked)) {
                $pending = new ApprovalResult(
                    $locked,
                    null,
                    $claim,
                    approvals: $this->dualApproval->releaseApprovalCount($locked),
                    requiredApprovals: DualApprovalPolicy::REQUIRED_APPROVALS,
                );
            }

            return $locked;
        });

        if ($failure !== null) {
            throw $failure;
        }

        return $pending ?? $this->gate->execute($proposal);
    }

    /**
     * Proposes releasing every eligible lane A claim in one batch (PRD 11.2). An open batch proposal
     * is superseded; claims that are not eligible are refused with 422.
     *
     * @param  list<int>|null  $claimIds  null for every eligible claim
     */
    public function proposeBatchRelease(?array $claimIds, User $creator): Proposal
    {
        return DB::transaction(function () use ($claimIds, $creator): Proposal {
            $eligible = $this->laneABatch->eligible()->lockForUpdate()
                ->when($claimIds !== null, fn ($query) => $query->whereIn('id', $claimIds))
                ->get();

            $notEligible = $claimIds === null ? [] : array_values(array_diff($claimIds, $eligible->modelKeys()));

            if ($notEligible !== [] || $eligible->isEmpty()) {
                throw ValidationException::withMessages([
                    'claim_ids' => [$notEligible === []
                        ? 'Tidak ada klaim lane A yang memenuhi syarat batch.'
                        : 'Klaim berikut tidak memenuhi syarat batch (lane A, cleared, tidak sampled): '.implode(', ', $notEligible).'.'],
                ]);
            }

            Proposal::query()
                ->where('kind', ProposalKind::BatchRelease)
                ->where('status', ProposalStatus::Proposed)
                ->update(['status' => ProposalStatus::Superseded, 'updated_at' => now()]);

            $now = CarbonImmutable::now('UTC');
            $payload = [
                'items' => $eligible->map(fn (Claim $claim): array => [
                    'claim_id' => $claim->id,
                    'claim_version' => $claim->version,
                    'evidence_hash' => $this->evidenceHasher->hash($claim),
                ])->values()->all(),
                'created_at' => IsoTime::format($now),
            ];

            $proposal = Proposal::query()->create([
                'claim_id' => null,
                'kind' => ProposalKind::BatchRelease,
                'claim_version' => null,
                'payload' => $payload,
                'payload_hash' => CanonicalJson::hash($payload),
                'suggested_action' => DecisionAction::Release,
                'status' => ProposalStatus::Proposed,
                'expires_at' => $now->addMinutes((int) config('siva.proposal_ttl_minutes')),
                'created_by_type' => 'user',
                'created_by_id' => $creator->id,
            ]);

            $this->auditLog->append('proposal.created', 'user', $creator->id, 'proposal', $proposal->id, [
                'kind' => ProposalKind::BatchRelease->value,
                'claim_count' => $eligible->count(),
                'payload_hash' => $proposal->payload_hash,
            ]);

            return $proposal;
        });
    }

    /**
     * Locks the claims of a batch proposal and checks that none changed or was decided since.
     *
     * @throws ClaimLockedException when a claim was decided in the meantime
     */
    private function batchStillMatches(Proposal $proposal): bool
    {
        /** @var list<array{claim_id: int, claim_version: int, evidence_hash: string}> $items */
        $items = $proposal->payload['items'] ?? [];
        $claims = Claim::query()->whereIn('id', array_column($items, 'claim_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        foreach ($items as $item) {
            $claim = $claims->get($item['claim_id']);

            if ($claim === null) {
                return false;
            }

            if ($claim->isLocked()) {
                throw ClaimLockedException::forClaim($claim->id);
            }

            if (! $this->matchesCurrentEvidence($item, $claim)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $payload  a decision payload or one batch item
     */
    private function matchesCurrentEvidence(array $payload, Claim $claim): bool
    {
        return (int) ($payload['claim_version'] ?? 0) === $claim->version
            && hash_equals((string) ($payload['evidence_hash'] ?? ''), $this->evidenceHasher->hash($claim));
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
