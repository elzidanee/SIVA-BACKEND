<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Configuration of one rule (R01..R12) inside a rule pack. The logic lives in code.
 */
#[Fillable(['pack_id', 'code', 'name', 'weight', 'params', 'enabled'])]
final class Rule extends Model
{
    /**
     * @return BelongsTo<RulePack, $this>
     */
    public function pack(): BelongsTo
    {
        return $this->belongsTo(RulePack::class, 'pack_id');
    }

    protected function casts(): array
    {
        return [
            'weight' => 'integer',
            'params' => 'array',
            'enabled' => 'boolean',
        ];
    }
}
