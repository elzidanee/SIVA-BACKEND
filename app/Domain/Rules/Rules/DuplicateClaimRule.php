<?php

declare(strict_types=1);

namespace App\Domain\Rules\Rules;

use App\Domain\Rules\Contracts\Rule;
use App\Domain\Rules\RuleContext;
use App\Domain\Rules\RuleFinding;
use App\Support\Money;

/**
 * R01 Klaim duplikat: another claim with the same member, provider and diagnosis, admitted at most
 * one day apart, with a total amount at most 1% apart. Severity 5 on the same date and ≤ 0.5%, else 4.
 */
final class DuplicateClaimRule implements Rule
{
    public function code(): string
    {
        return 'R01';
    }

    public function evaluate(RuleContext $ctx): ?RuleFinding
    {
        $claim = $ctx->claim;

        if (Money::compare($claim->total_amount, '0') <= 0) {
            return null;
        }

        $maxDays = (int) $ctx->param('R01', 'max_days', 1);
        $maxPercent = (string) $ctx->param('R01', 'max_amount_pct', '1.0');
        $sameDayPercent = (string) $ctx->param('R01', 'same_day_amount_pct', '0.5');

        $severity = 0;
        $refs = [];
        $values = [];

        foreach ($ctx->history->sameEpisodeCandidates($claim, $maxDays) as $other) {
            $percent = Money::percentDifference($claim->total_amount, $other->total_amount, $claim->total_amount);

            if (bccomp($percent, $maxPercent, 4) > 0) {
                continue;
            }

            $dayDifference = (int) abs($claim->admission_date->diffInDays($other->admission_date));
            $severity = max($severity, $dayDifference === 0 && bccomp($percent, $sameDayPercent, 4) <= 0 ? 5 : 4);

            $refs[] = ['claim_id' => $other->id, 'claim_no' => $other->claim_no];
            $values[] = [
                'claim_no' => $other->claim_no,
                'admission_date' => $other->admission_date->toDateString(),
                'total_amount' => $other->total_amount,
                'admission_day_difference' => $dayDifference,
                'amount_difference_pct' => bcadd($percent, '0', 2),
            ];
        }

        if ($refs === []) {
            return null;
        }

        $claimNos = implode(', ', array_column($refs, 'claim_no'));

        return RuleFinding::make(
            'R01',
            $severity,
            "Klaim ini mirip dengan klaim {$claimNos} (anggota, faskes, dan diagnosis sama dengan tanggal masuk dan total berdekatan). Perlu ditinjau sebagai kemungkinan klaim ganda.",
            refs: $refs,
            values: $values,
        );
    }
}
