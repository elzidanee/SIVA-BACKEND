<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One row of the hash-chained audit log. Insert-only: a database trigger rejects UPDATE and
 * DELETE (PRD 8.3). Rows are written only through the AuditLog service (PRD 11.5).
 */
#[Fillable([
    'seq', 'actor_type', 'actor_id', 'event', 'subject_type', 'subject_id', 'payload',
    'prev_hash', 'hash', 'created_at',
])]
final class AuditLogEntry extends Model
{
    public $timestamps = false;

    protected $table = 'audit_log';

    /**
     * Microsecond precision: `created_at` is part of the hashed content (PRD 11.5).
     */
    protected $dateFormat = 'Y-m-d H:i:s.uP';

    protected function casts(): array
    {
        return [
            'seq' => 'integer',
            'payload' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }
}
