<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ClarificationStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['proposal_id', 'claim_id', 'doc_types', 'message_draft', 'status', 'sent_at', 'answered_at'])]
final class ClarificationRequest extends Model
{
    /**
     * @return BelongsTo<Proposal, $this>
     */
    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class);
    }

    /**
     * @return BelongsTo<Claim, $this>
     */
    public function claim(): BelongsTo
    {
        return $this->belongsTo(Claim::class);
    }

    protected function casts(): array
    {
        return [
            'doc_types' => 'array',
            'status' => ClarificationStatus::class,
            'sent_at' => 'immutable_datetime',
            'answered_at' => 'immutable_datetime',
        ];
    }
}
