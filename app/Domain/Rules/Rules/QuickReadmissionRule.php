<?php

declare(strict_types=1);

namespace App\Domain\Rules\Rules;

use App\Domain\Rules\Contracts\Rule;
use App\Domain\Rules\RuleContext;
use App\Domain\Rules\RuleFinding;

/**
 * R11 Rawat ulang cepat: another claim of the same member discharged at most 30 days before this
 * admission. Pairs that meet the R03 condition are skipped (D-017). Severity 3 when ≤ 7 days, else 2.
 */
final class QuickReadmissionRule implements Rule
{
    public function code(): string
    {
        return 'R11';
    }

    public function evaluate(RuleContext $ctx): ?RuleFinding
    {
        $claim = $ctx->claim;
        $maxDays = (int) $ctx->param('R11', 'max_days', 30);
        $highSeverityDays = (int) $ctx->param('R11', 'high_severity_days', 7);
        $splitGapHours = (int) $ctx->param('R03', 'max_gap_hours', EpisodeSplitRule::DEFAULT_MAX_GAP_HOURS);

        $severity = 0;
        $refs = [];
        $values = [];

        foreach ($ctx->history->dischargedBefore($claim, $maxDays) as $earlier) {
            if (EpisodeSplitRule::isSplitPair($claim, $earlier, $splitGapHours)) {
                continue;
            }

            $days = (int) $earlier->discharge_date->diffInDays($claim->admission_date, false);
            $severity = max($severity, $days <= $highSeverityDays ? 3 : 2);
            $refs[] = ['claim_id' => $earlier->id, 'claim_no' => $earlier->claim_no];
            $values[] = [
                'claim_no' => $earlier->claim_no,
                'previous_discharge_date' => $earlier->discharge_date->toDateString(),
                'admission_date' => $claim->admission_date->toDateString(),
                'days_since_discharge' => $days,
            ];
        }

        if ($refs === []) {
            return null;
        }

        $closest = min(array_column($values, 'days_since_discharge'));
        $claimNos = implode(', ', array_column($refs, 'claim_no'));

        return RuleFinding::make(
            'R11',
            $severity,
            "Anggota dirawat lagi {$closest} hari setelah keluar dari perawatan sebelumnya ({$claimNos}). Perlu ditinjau.",
            refs: $refs,
            values: $values,
        );
    }
}
