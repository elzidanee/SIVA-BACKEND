<?php

declare(strict_types=1);

namespace App\Agent\Orchestrator;

use App\Enums\RunStatus;
use App\Jobs\RunAgent;
use App\Models\AgentRun;
use App\Models\Claim;
use App\Support\Exceptions\ClaimLockedException;
use App\Support\Exceptions\RunAlreadyActiveException;
use Illuminate\Support\Facades\DB;

/**
 * Creates a queued run and dispatches it. Only one active run per claim (PRD Bagian 13).
 */
final class AgentRunStarter
{
    /** @var list<RunStatus> */
    public const ACTIVE_STATUSES = [
        RunStatus::Queued,
        RunStatus::Running,
        RunStatus::WaitingApproval,
        RunStatus::WaitingClarification,
    ];

    public function start(Claim $claim): AgentRun
    {
        $run = DB::transaction(function () use ($claim): AgentRun {
            /** @var Claim $locked */
            $locked = Claim::query()->whereKey($claim->id)->lockForUpdate()->firstOrFail();

            if ($locked->isLocked()) {
                throw ClaimLockedException::forClaim($locked->id);
            }

            $hasActiveRun = AgentRun::query()
                ->where('claim_id', $locked->id)
                ->whereIn('status', self::ACTIVE_STATUSES)
                ->exists();

            if ($hasActiveRun) {
                throw new RunAlreadyActiveException("Klaim #{$locked->id} sudah memiliki run agen yang aktif.");
            }

            return AgentRun::query()->create([
                'claim_id' => $locked->id,
                'status' => RunStatus::Queued,
                'step_count' => 0,
                'clarification_cycles' => 0,
                'max_steps' => (int) config('siva.agent.max_steps'),
                'llm_mode' => (string) config('siva.llm.mode'),
            ]);
        });

        RunAgent::dispatch($run->id)->afterCommit();

        return $run;
    }
}
