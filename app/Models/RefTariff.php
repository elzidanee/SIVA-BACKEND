<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Fictitious reference data with a composite primary key (PRD 8.2).
 * Eloquent has no composite keys, so rows are inserted and queried, never updated by key.
 */
#[Fillable(['item_code', 'room_class', 'median', 'max_ref'])]
final class RefTariff extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'ref_tariffs';

    protected $primaryKey = null;

    protected function casts(): array
    {
        return ['median' => 'decimal:2', 'max_ref' => 'decimal:2'];
    }
}
