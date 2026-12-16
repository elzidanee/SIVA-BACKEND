<?php

declare(strict_types=1);

namespace App\Domain\Rules\Rules;

use App\Domain\Rules\Contracts\Rule;
use App\Domain\Rules\RuleContext;
use App\Domain\Rules\RuleFinding;
use App\Models\Claim;

/**
 * R03 Pemecahan episode: an earlier claim of the same member, provider and diagnosis discharged
 * 0–24 hours before this admission. Dates carry no time, so the gap is whole days × 24 hours.
 * Severity 5 when the gap is ≤ 6 hours (same day), else 4.
 */
final class EpisodeSplitRule implements Rule
{
    public const DEFAULT_MAX_GAP_HOURS = 24;

    public function code(): string
    {
        return 'R03';
    }

    /**
     * Whether `$earlier` and `$later` form a split episode (also used by R11 to skip such pairs).
     */
    public static function isSplitPair(Claim $later, Claim $earlier, int $maxGapHours): bool
    {
        if ($later->member_id !== $earlier->member_id
            || $later->provider_id !== $earlier->provider_id
            || $later->dx_code !== $earlier->dx_code) {
            return false;
        }

        $gapHours = self::gapHours($later, $earlier);

        return $gapHours >= 0 && $gapHours <= $maxGapHours;
    }

    public function evaluate(RuleContext $ctx): ?RuleFinding
    {
        $claim = $ctx->claim;
        $maxGapHours = (int) $ctx->param('R03', 'max_gap_hours', self::DEFAULT_MAX_GAP_HOURS);
        $highSeverityHours = (int) $ctx->param('R03', 'high_severity_gap_hours', 6);

        $severity = 0;
        $refs = [];
        $values = [];

        foreach ($ctx->history->dischargedBefore($claim, intdiv($maxGapHours, 24)) as $earlier) {
            if (! self::isSplitPair($claim, $earlier, $maxGapHours)) {
                continue;
            }

            $gapHours = self::gapHours($claim, $earlier);
            $severity = max($severity, $gapHours <= $highSeverityHours ? 5 : 4);
            $refs[] = ['claim_id' => $earlier->id, 'claim_no' => $earlier->claim_no];
            $values[] = [
                'claim_no' => $earlier->claim_no,
                'previous_discharge_date' => $earlier->discharge_date->toDateString(),
                'admission_date' => $claim->admission_date->toDateString(),
                'gap_hours' => $gapHours,
            ];
        }

        if ($refs === []) {
            return null;
        }

        $claimNos = implode(', ', array_column($refs, 'claim_no'));

        return RuleFinding::make(
            'R03',
            $severity,
            "Klaim ini dimulai paling lama 24 jam setelah klaim {$claimNos} selesai (anggota, faskes, dan diagnosis sama). Perlu ditinjau sebagai kemungkinan pemecahan episode.",
            refs: $refs,
            values: $values,
        );
    }

    private static function gapHours(Claim $later, Claim $earlier): int
    {
        return (int) $earlier->discharge_date->diffInDays($later->admission_date, false) * 24;
    }
}
