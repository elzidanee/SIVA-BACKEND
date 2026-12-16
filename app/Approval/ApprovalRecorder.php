<?php

declare(strict_types=1);

namespace App\Approval;

use App\Enums\ReasonCode;
use App\Models\Approval;
use App\Models\Proposal;
use App\Models\User;
use App\Support\CanonicalJson;
use App\Support\IsoTime;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Builds, hashes and signs approval objects (PRD 11.3 step 5), and recomputes them for verification.
 */
final class ApprovalRecorder
{
    public function __construct(private readonly Signer $signer) {}

    public function record(Proposal $proposal, User $approver, string $action, ?ReasonCode $reasonCode, ?string $reasonText): Approval
    {
        $signedAt = CarbonImmutable::now('UTC')->startOfSecond();
        $approvalHash = self::hash($proposal->id, $proposal->payload_hash, $action, $reasonCode?->value, $reasonText, $approver->id, $signedAt);

        return Approval::query()->create([
            'proposal_id' => $proposal->id,
            'approver_id' => $approver->id,
            'approver_role' => $approver->role,
            'action' => $action,
            'reason_code' => $reasonCode?->value,
            'reason_text' => $reasonText,
            'approval_hash' => $approvalHash,
            'signature' => $this->signer->sign($approvalHash),
            'signed_at' => $signedAt,
        ]);
    }

    /**
     * True when the stored approval still matches the proposal's payload hash and its signature.
     */
    public function isAuthentic(Approval $approval, Proposal $proposal): bool
    {
        $expectedHash = self::hash(
            $proposal->id,
            $proposal->payload_hash,
            $approval->action,
            $approval->reason_code,
            $approval->reason_text,
            $approval->approver_id,
            $approval->signed_at,
        );

        return hash_equals($approval->approval_hash, $expectedHash)
            && $this->signer->verify($approval->approval_hash, $approval->signature);
    }

    public static function hash(
        int $proposalId,
        string $payloadHash,
        string $action,
        ?string $reasonCode,
        ?string $reasonText,
        int $approverId,
        DateTimeInterface $signedAt,
    ): string {
        return CanonicalJson::hash([
            'proposal_id' => $proposalId,
            'payload_hash' => $payloadHash,
            'action' => $action,
            'reason_code' => $reasonCode,
            'reason_text' => $reasonText,
            'approver_id' => $approverId,
            'signed_at' => IsoTime::format($signedAt),
        ]);
    }
}
