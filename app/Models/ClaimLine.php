<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\LineCategory;
use App\Models\Concerns\GuardsLockedClaim;
use Database\Factories\ClaimLineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One billed line of a claim. For category `tindakan`, `item_code` is a procedure code.
 */
#[Fillable(['claim_id', 'item_code', 'category', 'description', 'qty', 'unit_price', 'amount', 'performed_at'])]
final class ClaimLine extends Model
{
    /** @use HasFactory<ClaimLineFactory> */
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
            'category' => LineCategory::class,
            'qty' => 'integer',
            'unit_price' => 'decimal:2',
            'amount' => 'decimal:2',
            'performed_at' => 'immutable_datetime',
        ];
    }
}
