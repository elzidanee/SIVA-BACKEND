<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\RunStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'claim_id', 'status', 'plan', 'step_count', 'max_steps', 'clarification_cycles',
    'llm_mode', 'error', 'started_at', 'ended_at',
])]
final class AgentRun extends Model
{
    /**
     * @return BelongsTo<Claim, $this>
     */
    public function claim(): BelongsTo
    {
        return $this->belongsTo(Claim::class);
    }

    /**
     * @return HasMany<AgentStep, $this>
     */
    public function steps(): HasMany
    {
        return $this->hasMany(AgentStep::class, 'run_id')->orderBy('seq');
    }

    protected function casts(): array
    {
        return [
            'status' => RunStatus::class,
            'plan' => 'array',
            'step_count' => 'integer',
            'max_steps' => 'integer',
            'clarification_cycles' => 'integer',
            'started_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
        ];
    }
}
