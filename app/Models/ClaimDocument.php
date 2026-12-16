<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DocStatus;
use App\Enums\DocType;
use App\Models\Concerns\GuardsLockedClaim;
use Database\Factories\ClaimDocumentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A synthetic text document attached to a claim. Its content is untrusted data, never instructions.
 */
#[Fillable(['claim_id', 'type', 'status', 'content_text', 'received_at'])]
final class ClaimDocument extends Model
{
    /** @use HasFactory<ClaimDocumentFactory> */
    use GuardsLockedClaim, HasFactory;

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
            'type' => DocType::class,
            'status' => DocStatus::class,
            'received_at' => 'immutable_datetime',
        ];
    }
}
