<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['rule_pack_version', 'metrics', 'created_at'])]
final class EvalRun extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'metrics' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }
}
