<?php

declare(strict_types=1);

namespace App\Jobs\Concerns;

use App\Approval\AuditLog;
use App\Enums\RunStatus;
use App\Models\AgentRun;
use Carbon\CarbonImmutable;

/**
 * Marks an agent run as failed and audits it. Used when a job gives up, and when a retried job
 * finds its run still `running` because the previous attempt was killed (timeout or worker stop):
 * such a run cannot be continued safely, and a failed run frees the claim for a new run.
 */
trait FailsAgentRun
{
    private function markRunFailed(int $runId, string $error): void
    {
        $run = AgentRun::query()->find($runId);

        if ($run === null || in_array($run->status, [RunStatus::Completed, RunStatus::Failed], true)) {
            return;
        }

        $run->forceFill([
            'status' => RunStatus::Failed,
            'error' => mb_substr($error, 0, 2000),
            'ended_at' => CarbonImmutable::now('UTC'),
        ])->save();

        app(AuditLog::class)->append('run.completed', 'agent', $run->id, 'claim', $run->claim_id, [
            'run_id' => $run->id,
            'status' => RunStatus::Failed->value,
            'error' => $run->error,
        ]);
    }

    private function interruptedMessage(): string
    {
        return 'Run terhenti sebelum selesai (batas waktu job atau worker berhenti). Jalankan ulang lewat POST /claims/{id}/runs.';
    }
}
