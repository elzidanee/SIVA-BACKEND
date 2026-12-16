<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Agent\Orchestrator\AgentRunner;
use App\Approval\AuditLog;
use App\Enums\RunStatus;
use App\Models\AgentRun;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Continues a paused agent run (PRD 10.6 butir 4): after the hospital answered (documents
 * received) or after the clarification was declined or expired (D-018).
 */
final class ResumeAgentRun implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    /**
     * @param  list<int>  $receivedDocumentIds
     */
    public function __construct(
        public readonly int $runId,
        public readonly array $receivedDocumentIds = [],
    ) {}

    public function uniqueId(): string
    {
        return (string) $this->runId;
    }

    public function handle(AgentRunner $runner, AuditLog $auditLog): void
    {
        $run = AgentRun::query()->find($this->runId);

        if ($run === null || ! in_array($run->status, [RunStatus::WaitingApproval, RunStatus::WaitingClarification], true)) {
            return;
        }

        $auditLog->append('run.resumed', 'agent', $run->id, 'claim', $run->claim_id, [
            'run_id' => $run->id,
            'from_status' => $run->status->value,
            'received_document_ids' => $this->receivedDocumentIds,
        ]);

        $run = $runner->resume($run, $this->receivedDocumentIds);

        $auditLog->append(RunAgent::auditEventFor($run->status), 'agent', $run->id, 'claim', $run->claim_id, [
            'run_id' => $run->id,
            'status' => $run->status->value,
            'step_count' => $run->step_count,
            'error' => $run->error,
        ]);
    }

    public function failed(?Throwable $exception): void
    {
        $run = AgentRun::query()->find($this->runId);

        if ($run === null) {
            return;
        }

        $run->forceFill([
            'status' => RunStatus::Failed,
            'error' => mb_substr((string) $exception?->getMessage(), 0, 2000),
            'ended_at' => CarbonImmutable::now('UTC'),
        ])->save();

        app(AuditLog::class)->append('run.completed', 'agent', $run->id, 'claim', $run->claim_id, [
            'run_id' => $run->id,
            'status' => RunStatus::Failed->value,
            'error' => $run->error,
        ]);
    }
}
