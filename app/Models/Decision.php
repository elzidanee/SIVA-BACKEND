<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DecisionAction;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A final human decision. Insert-only: a database trigger rejects UPDATE and DELETE (PRD 8.3).
 * Only DecisionGate may create rows.
 */
#[Fillable(['claim_id', 'claim_version', 'proposal_id', 'action', 'reason_code', 'reason_text', 'decided_at'])]
final class Decision extends Model
{
    public $timestamps = false;

    /**
     * @return BelongsTo<Claim, $this>
     */
    public function claim(): BelongsTo
    {
        return $this->belongsTo(Claim::class);
    }

    /**
     * @return BelongsTo<Proposal, $this>
     */
    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class);
    }

    protected function casts(): array
    {
        return [
            'claim_version' => 'integer',
            'action' => DecisionAction::class,
            'decided_at' => 'immutable_datetime',
        ];
    }
}
