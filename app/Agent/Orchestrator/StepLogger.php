<?php

declare(strict_types=1);

namespace App\Agent\Orchestrator;

use App\Enums\StepType;
use App\Models\AgentRun;
use App\Models\AgentStep;

/**
 * Appends a step to a run's trace (`agent_steps`) with the next `seq` (PRD 10.5).
 */
final class StepLogger
{
    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $output
     */
    public function log(AgentRun $run, StepType $type, ?string $toolName, array $input, array $output, string $status, int $latencyMs): AgentStep
    {
        $nextSeq = (int) AgentStep::query()->where('run_id', $run->id)->max('seq') + 1;

        return AgentStep::query()->create([
            'run_id' => $run->id,
            'seq' => $nextSeq,
            'type' => $type,
            'tool_name' => $toolName,
            'input' => $input,
            'output' => $output,
            'status' => $status,
            'latency_ms' => $latencyMs,
        ]);
    }
}
