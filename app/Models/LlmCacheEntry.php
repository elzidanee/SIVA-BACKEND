<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Cached LLM response keyed by sha256 of the canonical prompt (PRD 10.9, P1).
 */
#[Fillable(['key_hash', 'response', 'created_at'])]
final class LlmCacheEntry extends Model
{
    public const UPDATED_AT = null;

    public $incrementing = false;

    protected $table = 'llm_cache';

    protected $primaryKey = 'key_hash';

    protected $keyType = 'string';

    protected function casts(): array
    {
        return [
            'response' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }
}
