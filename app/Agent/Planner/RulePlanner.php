<?php

declare(strict_types=1);

namespace App\Agent\Planner;

use App\Agent\Orchestrator\RunState;

/**
 * Deterministic planner (PRD 10.4). Each turn it picks the first tool whose condition holds.
 * Rules 1–5 need tools from M2 (extract_from_document, lookup_tariff, peer_benchmark,
 * detect_duplicate_episode, request_clarification) and are added with them; in M1 only rule 6 applies:
 * calc_priority → draft_review_memo → propose_decision.
 */
final class RulePlanner implements Planner
{
    public function name(): string
    {
        return 'rule';
    }

    public function next(RunState $state): PlannedStep
    {
        $args = ['claim_id' => $state->claim->id];

        if (! $state->hasExecuted('calc_priority')) {
            return new PlannedStep('calc_priority', $args, 'Hitung skor, lane, dan usulan aksi dari temuan terkini.');
        }

        if (! $state->hasExecuted('draft_review_memo')) {
            return new PlannedStep('draft_review_memo', $args, 'Susun memo tinjauan berbukti.');
        }

        return new PlannedStep('propose_decision', $args, 'Ajukan usulan keputusan untuk ditinjau manusia.');
    }
}
