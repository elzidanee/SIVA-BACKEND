<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Fictitious reference data keyed by its string code (PRD 8.2).
 */
#[Fillable(['code', 'name', 'category'])]
final class RefItem extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'ref_items';

    protected $primaryKey = 'code';

    protected $keyType = 'string';
}
