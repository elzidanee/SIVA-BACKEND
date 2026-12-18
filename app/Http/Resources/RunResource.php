<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\AgentRun;
use App\Models\AgentStep;
use App\Support\IsoTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use stdClass;

/**
 * An agent run with its trace; `?after_seq=` returns only later steps for incremental polling.
 *
 * @mixin AgentRun
 */
final class RunResource extends JsonResource
{
    private int $afterSeq = 0;

    /**
     * Keep only steps after this sequence number (GET /runs/{id}?after_seq=).
     */
    public function afterSeq(int $seq): self
    {
        $this->afterSeq = max(0, $seq);

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'claim_id' => $this->claim_id,
            'status' => $this->status->value,
            'step_count' => $this->step_count,
            'max_steps' => $this->max_steps,
            'clarification_cycles' => $this->clarification_cycles,
            'llm_mode' => $this->llm_mode,
            'error' => $this->error,
            'started_at' => IsoTime::format($this->started_at),
            'ended_at' => IsoTime::format($this->ended_at),
            'created_at' => IsoTime::format($this->created_at),
            'steps' => $this->steps()
                ->where('seq', '>', $this->afterSeq)
                ->orderBy('seq')
                ->get()
                ->map(fn (AgentStep $step): array => [
                    'seq' => $step->seq,
                    'type' => $step->type->value,
                    'tool_name' => $step->tool_name,
                    /** @var object Argumen atau konteks langkah; isinya tergantung `type`. */
                    'input' => $step->input === [] ? new stdClass : $step->input,
                    /** @var object Hasil langkah; isinya tergantung `type`. */
                    'output' => $step->output === [] ? new stdClass : $step->output,
                    'status' => $step->status,
                    'latency_ms' => $step->latency_ms,
                    'created_at' => IsoTime::format($step->created_at),
                ])
                ->all(),
        ];
    }
}
