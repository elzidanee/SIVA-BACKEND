<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['claim_id', 'run_id', 'claim_version', 'body_md', 'validated', 'created_at'])]
final class Memo extends Model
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
            'validated' => 'boolean',
            'created_at' => 'immutable_datetime',
        ];
    }
}
