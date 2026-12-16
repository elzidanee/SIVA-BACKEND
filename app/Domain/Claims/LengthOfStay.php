<?php

declare(strict_types=1);

namespace App\Domain\Claims;

use App\Models\Claim;

/**
 * Length of stay in days: discharge date minus admission date, never below zero (PRD 9.2 R06).
 */
final class LengthOfStay
{
    public static function days(Claim $claim): int
    {
        return max(0, (int) $claim->admission_date->diffInDays($claim->discharge_date, false));
    }
}
