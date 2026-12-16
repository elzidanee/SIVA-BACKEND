<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\StepType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['run_id', 'seq', 'type', 'tool_name', 'input', 'output', 'status', 'latency_ms', 'created_at'])]
final class AgentStep extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return BelongsTo<AgentRun, $this>
     */
    public function run(): BelongsTo
    {
        return $this->belongsTo(AgentRun::class, 'run_id');
    }

    protected function casts(): array
    {
        return [
            'seq' => 'integer',
            'type' => StepType::class,
            'input' => 'array',
            'output' => 'array',
            'latency_ms' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }
}
