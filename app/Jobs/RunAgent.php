<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Agent\Orchestrator\AgentRunner;
use App\Approval\AuditLog;
use App\Enums\RunStatus;
use App\Jobs\Concerns\FailsAgentRun;
use App\Models\AgentRun;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Runs the agent loop for a queued run (PRD 15). Audit events are written here, outside app/Agent.
 */
final class RunAgent implements ShouldBeUnique, ShouldQueue
{
    use FailsAgentRun, Queueable;

    public int $tries = 3;

    public int $timeout = 300;

    public function __construct(public readonly int $runId) {}

    public function uniqueId(): string
    {
        return (string) $this->runId;
    }

    public function handle(AgentRunner $runner, AuditLog $auditLog): void
    {
        $run = AgentRun::query()->find($this->runId);

        if ($run?->status === RunStatus::Running && $this->attempts() > 1) {
            $this->markRunFailed($run->id, $this->interruptedMessage());

            return;
        }

        if ($run === null || $run->status !== RunStatus::Queued) {
            return;
        }

        $auditLog->append('run.started', 'agent', $run->id, 'claim', $run->claim_id, [
            'run_id' => $run->id,
            'llm_mode' => $run->llm_mode,
        ]);

        $run = $runner->run($run);

        $auditLog->append(self::auditEventFor($run->status), 'agent', $run->id, 'claim', $run->claim_id, [
            'run_id' => $run->id,
            'status' => $run->status->value,
            'step_count' => $run->step_count,
            'error' => $run->error,
        ]);
    }

    /**
     * `run.paused` while the run waits for a person, otherwise `run.completed`.
     */
    public static function auditEventFor(RunStatus $status): string
    {
        return in_array($status, [RunStatus::WaitingApproval, RunStatus::WaitingClarification], true) ? 'run.paused' : 'run.completed';
    }

    public function failed(?Throwable $exception): void
    {
        $this->markRunFailed($this->runId, (string) $exception?->getMessage());
    }
}
