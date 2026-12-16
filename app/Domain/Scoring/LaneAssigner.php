<?php

declare(strict_types=1);

namespace App\Domain\Scoring;

use App\Enums\Lane;
use App\Support\Money;

/**
 * Lane rules (PRD 9.3):
 * C when score ≥ 60 or total ≥ HIGH_VALUE_THRESHOLD; A when score < 20, total below the threshold,
 * no finding of severity ≥ 3 and no lane-forcing rule (R01, R03, R10); B otherwise.
 */
final class LaneAssigner
{
    /**
     * @param  iterable<FindingSummary>  $findings
     */
    public function assign(int $score, string $totalAmount, iterable $findings): Lane
    {
        $highValue = Money::normalize((string) config('siva.thresholds.high_value'));
        $isHighValue = Money::compare($totalAmount, $highValue) >= 0;

        if ($score >= (int) config('siva.scoring.lane_c_min_score') || $isHighValue) {
            return Lane::C;
        }

        $maxSeverity = (int) config('siva.scoring.lane_a_max_severity');
        /** @var list<string> $forcingRules */
        $forcingRules = config('siva.scoring.lane_forcing_rules');

        foreach ($findings as $finding) {
            if ($finding->severity > $maxSeverity || in_array($finding->ruleCode, $forcingRules, true)) {
                return Lane::B;
            }
        }

        return $score < (int) config('siva.scoring.lane_a_max_score') ? Lane::A : Lane::B;
    }
}
