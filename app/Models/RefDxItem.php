<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Fictitious reference data with a composite primary key (PRD 8.2).
 * Eloquent has no composite keys, so rows are inserted and queried, never updated by key.
 */
#[Fillable(['dx_code', 'item_code'])]
final class RefDxItem extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'ref_dx_item';

    protected $primaryKey = null;
}
