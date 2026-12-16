<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DecisionAction;
use App\Enums\ProposalKind;
use App\Enums\ProposalStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A request for human approval. Its payload never changes after creation (PRD 11.2).
 */
#[Fillable([
    'claim_id', 'kind', 'claim_version', 'payload', 'payload_hash', 'suggested_action',
    'status', 'expires_at', 'created_by_type', 'created_by_id',
])]
final class Proposal extends Model
{
    /**
     * @return BelongsTo<Claim, $this>
     */
    public function claim(): BelongsTo
    {
        return $this->belongsTo(Claim::class);
    }

    /**
     * @return HasMany<Approval, $this>
     */
    public function approvals(): HasMany
    {
        return $this->hasMany(Approval::class);
    }

    /**
     * @return HasOne<ClarificationRequest, $this>
     */
    public function clarificationRequest(): HasOne
    {
        return $this->hasOne(ClarificationRequest::class);
    }

    protected function casts(): array
    {
        return [
            'kind' => ProposalKind::class,
            'claim_version' => 'integer',
            'payload' => 'array',
            'suggested_action' => DecisionAction::class,
            'status' => ProposalStatus::class,
            'expires_at' => 'immutable_datetime',
        ];
    }
}
