<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Fictitious reference data with a composite primary key (PRD 8.2).
 * Eloquent has no composite keys, so rows are inserted and queried, never updated by key.
 */
#[Fillable(['dx_code', 'procedure_code'])]
final class RefDxProcedure extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'ref_dx_procedure';

    protected $primaryKey = null;
}
