<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Fictitious reference data keyed by its string code (PRD 8.2).
 */
#[Fillable(['code', 'name', 'los_min', 'los_max'])]
final class RefDiagnosis extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'ref_diagnoses';

    protected $primaryKey = 'code';

    protected $keyType = 'string';

    protected function casts(): array
    {
        return ['los_min' => 'integer', 'los_max' => 'integer'];
    }
}
