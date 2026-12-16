<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Injected anomaly labels, for evaluation only. Code under app/Agent must never read this (PRD 0.4).
 */
#[Fillable(['claim_id', 'anomaly_types'])]
final class GroundTruth extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'ground_truth';

    protected $primaryKey = 'claim_id';

    protected function casts(): array
    {
        return ['anomaly_types' => 'array'];
    }
}
