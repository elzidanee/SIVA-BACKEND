<?php

declare(strict_types=1);

namespace App\Agent\Planner;

use App\Agent\Orchestrator\RunState;

/**
 * Deterministic planner (PRD 10.4). Each turn it picks the first tool whose condition holds:
 *  1. documents received during the run and not yet extracted → extract_from_document, then run_rules
 *  2. R04 not yet supported → lookup_tariff for each flagged item (at most three)
 *  3. R05/R06 not yet supported → peer_benchmark
 *  4. R01/R03/R11 not yet supported → detect_duplicate_episode
 *  5. R09, no clarification yet for this claim version, cycles below the limit → request_clarification
 *  6. otherwise calc_priority → draft_review_memo → propose_decision
 *
 * Supporting lookups (2–4) count once per run, because documents never change claim data;
 * scoring, memo and proposal (6) are redone whenever the claim version changes.
 */
final class RulePlanner implements Planner
{
    private const MAX_TARIFF_LOOKUPS = 3;

    public function name(): string
    {
        return 'rule';
    }

    public function next(RunState $state): PlannedStep
    {
        $claimId = $state->claim->id;
        $args = ['claim_id' => $claimId];

        if ($state->pendingDocumentIds !== []) {
            return new PlannedStep('extract_from_document', [...$args, 'document_id' => $state->pendingDocumentIds[0]], 'Baca dokumen baru dari faskes dan bandingkan dengan data klaim.');
        }

        if ($state->documentsReceivedInRun && ! $state->hasExecuted('run_rules')) {
            return new PlannedStep('run_rules', $args, 'Jalankan ulang aturan setelah dokumen baru diterima.');
        }

        $tariffLookup = $this->nextTariffLookup($state);

        if ($tariffLookup !== null) {
            return $tariffLookup;
        }

        if ($state->hasAnyFinding('R05', 'R06') && ! $state->hasExecutedInRun('peer_benchmark')) {
            return new PlannedStep('peer_benchmark', $args, 'Bandingkan total dan lama rawat dengan klaim sejenis.');
        }

        if ($state->hasAnyFinding('R01', 'R03', 'R11') && ! $state->hasExecutedInRun('detect_duplicate_episode')) {
            return new PlannedStep('detect_duplicate_episode', $args, 'Periksa klaim lain anggota yang sama untuk duplikat atau episode terpisah.');
        }

        $incomplete = $state->finding('R09');

        if ($incomplete !== null && $state->canRequestClarification()) {
            return new PlannedStep('request_clarification', [
                ...$args,
                'doc_types' => array_values($incomplete['evidence']['values']['missing_doc_types'] ?? []),
            ], 'Minta dokumen wajib yang belum diterima kepada faskes.');
        }

        if (! $state->hasExecuted('calc_priority')) {
            return new PlannedStep('calc_priority', $args, 'Hitung skor, lane, dan usulan aksi dari temuan terkini.');
        }

        if (! $state->hasExecuted('draft_review_memo')) {
            return new PlannedStep('draft_review_memo', $args, 'Susun memo tinjauan berbukti.');
        }

        return new PlannedStep('propose_decision', $args, 'Ajukan usulan keputusan untuk ditinjau manusia.');
    }

    private function nextTariffLookup(RunState $state): ?PlannedStep
    {
        $finding = $state->finding('R04');

        if ($finding === null) {
            return null;
        }

        $lookedUp = array_map(
            fn (array $call): string => (string) ($call['args']['item_code'] ?? ''),
            array_filter($state->executedInRun, fn (array $call): bool => $call['tool'] === 'lookup_tariff'),
        );

        if (count($lookedUp) >= self::MAX_TARIFF_LOOKUPS) {
            return null;
        }

        foreach ($finding['evidence']['values'] ?? [] as $value) {
            $itemCode = (string) ($value['item_code'] ?? '');

            if ($itemCode !== '' && ! in_array($itemCode, $lookedUp, true)) {
                return new PlannedStep('lookup_tariff', [
                    'item_code' => $itemCode,
                    'room_class' => $state->claim->room_class,
                ], "Konfirmasi tarif referensi untuk item {$itemCode}.");
            }
        }

        return null;
    }
}
