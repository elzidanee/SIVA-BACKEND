<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A signed human approval bound to a proposal's payload hash (PRD 11.3).
 */
#[Fillable([
    'proposal_id', 'approver_id', 'approver_role', 'action', 'reason_code', 'reason_text',
    'approval_hash', 'signature', 'signed_at',
])]
final class Approval extends Model
{
    /**
     * @return BelongsTo<Proposal, $this>
     */
    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }

    protected function casts(): array
    {
        return [
            'approver_role' => UserRole::class,
            'signed_at' => 'immutable_datetime',
        ];
    }
}
