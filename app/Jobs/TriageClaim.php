<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Agent\Orchestrator\AgentRunStarter;
use App\Approval\AuditLog;
use App\Domain\Claims\ClaimAssessor;
use App\Enums\ClaimStatus;
use App\Enums\Lane;
use App\Models\Claim;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/**
 * Triage one imported claim version (PRD 9.4): run rules, score, assign a lane, then clear it or
 * send it to the agent. Idempotent per claim and version.
 */
final class TriageClaim implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    public function __construct(
        public readonly int $claimId,
        public readonly int $claimVersion,
    ) {}

    public function uniqueId(): string
    {
        return "{$this->claimId}:{$this->claimVersion}";
    }

    public function handle(ClaimAssessor $assessor, AuditLog $auditLog, AgentRunStarter $runStarter): void
    {
        $claim = Claim::query()->find($this->claimId);

        if ($claim === null || $claim->status !== ClaimStatus::Imported || $claim->version !== $this->claimVersion) {
            return;
        }

        $assessment = DB::transaction(function () use ($assessor, $auditLog, $claim) {
            $assessment = $assessor->triage($claim);

            $auditLog->append('claim.triaged', 'system', null, 'claim', $claim->id, [
                'claim_version' => $this->claimVersion,
                'score' => $assessment->score,
                'lane' => $assessment->lane->value,
                'sampled' => $assessment->sampled,
                'evidence_hash' => $assessment->evidenceHash,
            ]);

            return $assessment;
        });

        if ($assessment->lane !== Lane::A) {
            $runStarter->start($claim);
        }
    }
}
