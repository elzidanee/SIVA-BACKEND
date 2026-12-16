<?php

declare(strict_types=1);

namespace App\Domain\Reporting;

use App\Enums\DecisionAction;
use App\Enums\Lane;
use App\Enums\ProposalKind;
use App\Models\Claim;
use App\Models\Decision;
use App\Models\EvalRun;
use App\Support\IsoTime;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Figures for GET /dashboard/summary (PRD 14.3, 17.1):
 *  - claim counts per lane and status;
 *  - prevented_dispute_amount: total of claims decided `held` or `rejected` before release;
 *  - override_rate: share of human decisions on decision proposals that differ from the suggestion;
 *  - sampling: sampled lane A claims, how many were decided, how many were held or rejected;
 *  - the latest evaluation, if any.
 */
final class DashboardSummary
{
    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        $byLane = array_fill_keys(array_map(fn (Lane $lane): string => $lane->value, Lane::cases()), 0);

        foreach (Claim::query()->whereNotNull('lane')->groupBy('lane')->select('lane', DB::raw('count(*) as total'))->get() as $row) {
            $byLane[$row->lane->value] = (int) $row->getAttribute('total');
        }

        $byStatus = Claim::query()->groupBy('status')->orderBy('status')->select('status', DB::raw('count(*) as total'))->get()
            ->mapWithKeys(fn (Claim $row): array => [$row->status->value => (int) $row->getAttribute('total')])
            ->all();

        $heldOrRejected = [DecisionAction::Hold->value, DecisionAction::Reject->value];

        $prevented = (string) Decision::query()
            ->join('claims', 'claims.id', '=', 'decisions.claim_id')
            ->whereIn('decisions.action', $heldOrRejected)
            ->sum('claims.total_amount');

        $decided = Decision::query()
            ->join('proposals', 'proposals.id', '=', 'decisions.proposal_id')
            ->where('proposals.kind', ProposalKind::Decision);
        $decidedCount = (clone $decided)->count();
        $overridden = (clone $decided)->whereColumn('decisions.action', '!=', 'proposals.suggested_action')->count();

        $sampled = Claim::query()->where('sampled', true);
        $reviewed = (clone $sampled)->whereHas('decision')->count();
        $flagged = (clone $sampled)->whereHas('decision', fn ($query) => $query->whereIn('action', $heldOrRejected))->count();

        $latestEvaluation = EvalRun::query()->latest('id')->first();

        return [
            'counts' => ['by_lane' => $byLane, 'by_status' => (object) $byStatus],
            'prevented_dispute_amount' => Money::normalize($prevented === '' ? '0' : $prevented),
            'override_rate' => [
                'decided' => $decidedCount,
                'overridden' => $overridden,
                'rate' => $decidedCount === 0 ? '0.00' : bcdiv(bcmul((string) $overridden, '100', 4), (string) $decidedCount, 2),
            ],
            'sampling' => ['sampled' => (clone $sampled)->count(), 'reviewed' => $reviewed, 'flagged' => $flagged],
            'latest_evaluation' => $latestEvaluation === null ? null : [
                'id' => $latestEvaluation->id,
                'rule_pack_version' => $latestEvaluation->rule_pack_version,
                'metrics' => $latestEvaluation->metrics,
                'created_at' => IsoTime::format($latestEvaluation->created_at),
            ],
        ];
    }
}
