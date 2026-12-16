<?php

declare(strict_types=1);

namespace App\Domain\Scoring;

use DateTimeInterface;

/**
 * priority_score = score × ln(1 + total / 1 000 000) × (1 + min(age_hours, 72) / 72),
 * rounded to two decimals and returned as a string (PRD 9.3).
 */
final class PriorityCalculator
{
    private const MAX_AGE_HOURS = 72;

    public function calculate(int $score, string $totalAmount, DateTimeInterface $createdAt, DateTimeInterface $now): string
    {
        $ageHours = max(0, ($now->getTimestamp() - $createdAt->getTimestamp()) / 3600);
        $ageFactor = 1 + min($ageHours, self::MAX_AGE_HOURS) / self::MAX_AGE_HOURS;
        $valueFactor = log(1 + ((float) $totalAmount) / 1_000_000);

        return number_format(round($score * $valueFactor * $ageFactor, 2), 2, '.', '');
    }
}
