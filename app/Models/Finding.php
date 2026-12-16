<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A deterministic rule finding for one claim version. Old versions are kept (PRD 8.3).
 */
#[Fillable(['claim_id', 'run_id', 'claim_version', 'rule_code', 'severity', 'score', 'evidence', 'explanation', 'created_at'])]
final class Finding extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return BelongsTo<Claim, $this>
     */
    public function claim(): BelongsTo
    {
        return $this->belongsTo(Claim::class);
    }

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
            'claim_version' => 'integer',
            'severity' => 'integer',
            'score' => 'integer',
            'evidence' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }
}
