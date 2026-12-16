<?php

declare(strict_types=1);

namespace App\Domain\Claims;

use App\Domain\Rules\RuleEngine;
use App\Domain\Rules\ScoredFinding;
use App\Domain\Scoring\ActionSuggester;
use App\Domain\Scoring\FindingSummary;
use App\Domain\Scoring\LaneAssigner;
use App\Domain\Scoring\PriorityCalculator;
use App\Domain\Scoring\Sampler;
use App\Domain\Scoring\Scorer;
use App\Enums\ClaimStatus;
use App\Enums\Lane;
use App\Models\Claim;
use App\Models\Finding;
use App\Support\Exceptions\InvalidTransitionException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Runs rules, stores the findings of the current claim version, and recomputes score, lane,
 * priority, sampling and evidence hash (PRD 9.3, 9.4). Older versions' findings are kept.
 */
final class ClaimAssessor
{
    public function __construct(
        private readonly RuleEngine $engine,
        private readonly Scorer $scorer,
        private readonly LaneAssigner $laneAssigner,
        private readonly PriorityCalculator $priorityCalculator,
        private readonly ActionSuggester $actionSuggester,
        private readonly Sampler $sampler,
        private readonly EvidenceHasher $evidenceHasher,
    ) {}

    /**
     * Triage an imported claim: assess it, then clear it (lane A) or send it to investigation (B/C).
     */
    public function triage(Claim $claim): Assessment
    {
        return DB::transaction(function () use ($claim): Assessment {
            $claim = $this->lockForUpdate($claim);

            if ($claim->status !== ClaimStatus::Imported) {
                throw InvalidTransitionException::forClaim($claim->id, $claim->status, ClaimStatus::Investigating);
            }

            $assessment = $this->assessLocked($claim, null, null);
            $claim->transitionTo($assessment->lane === Lane::A ? ClaimStatus::Cleared : ClaimStatus::Investigating);
            $claim->save();

            return $assessment;
        });
    }

    /**
     * Run all rules, or only `$codes`, and store findings for the current version.
     *
     * @param  list<string>|null  $codes
     */
    public function assess(Claim $claim, ?int $runId = null, ?array $codes = null): Assessment
    {
        return DB::transaction(fn (): Assessment => $this->assessLocked($this->lockForUpdate($claim), $runId, $codes));
    }

    /**
     * Recompute score, lane, priority and hash from the stored findings, without running rules.
     */
    public function recalculate(Claim $claim): Assessment
    {
        return DB::transaction(function () use ($claim): Assessment {
            $claim = $this->lockForUpdate($claim);
            $assessment = $this->computeAssessment($claim);
            $this->applyAssessment($claim, $assessment);

            return $assessment;
        });
    }

    /**
     * @param  list<string>|null  $codes
     */
    private function assessLocked(Claim $claim, ?int $runId, ?array $codes): Assessment
    {
        $results = $codes === null ? $this->engine->run($claim) : $this->engine->runOnly($claim, $codes);

        Finding::query()
            ->where('claim_id', $claim->id)
            ->where('claim_version', $claim->version)
            ->when($codes !== null, fn ($query) => $query->whereIn('rule_code', $codes))
            ->delete();

        foreach ($results as $result) {
            $this->storeFinding($claim, $runId, $result);
        }

        $assessment = $this->computeAssessment($claim);
        $this->applyAssessment($claim, $assessment);

        return $assessment;
    }

    private function storeFinding(Claim $claim, ?int $runId, ScoredFinding $result): void
    {
        Finding::query()->create([
            'claim_id' => $claim->id,
            'run_id' => $runId,
            'claim_version' => $claim->version,
            'rule_code' => $result->finding->ruleCode,
            'severity' => $result->finding->severity,
            'score' => $result->score,
            'evidence' => $result->finding->evidence,
            'explanation' => $result->finding->explanation,
        ]);
    }

    private function computeAssessment(Claim $claim): Assessment
    {
        $findings = Finding::query()
            ->where('claim_id', $claim->id)
            ->where('claim_version', $claim->version)
            ->orderBy('rule_code')
            ->orderBy('id')
            ->get();

        $summaries = $findings
            ->map(fn (Finding $finding): FindingSummary => new FindingSummary($finding->rule_code, $finding->severity, $finding->score))
            ->all();

        $score = $this->scorer->score($summaries);
        $lane = $this->laneAssigner->assign($score, $claim->total_amount, $summaries);
        $claim->unsetRelation('documents')->unsetRelation('lines');

        return new Assessment(
            score: $score,
            lane: $lane,
            priorityScore: $this->priorityCalculator->calculate($score, $claim->total_amount, $claim->created_at, CarbonImmutable::now()),
            sampled: $lane === Lane::A && $this->sampler->isSampled($claim->claim_no),
            suggestedAction: $this->actionSuggester->suggest($score, RequiredDocuments::missing($claim) !== []),
            evidenceHash: $this->evidenceHasher->hash($claim),
            findingIds: $findings->pluck('id')->map(fn ($id): int => (int) $id)->all(),
        );
    }

    private function applyAssessment(Claim $claim, Assessment $assessment): void
    {
        $claim->forceFill([
            'score' => $assessment->score,
            'lane' => $assessment->lane,
            'priority_score' => $assessment->priorityScore,
            'sampled' => $assessment->sampled,
            'evidence_hash' => $assessment->evidenceHash,
        ])->save();
    }

    private function lockForUpdate(Claim $claim): Claim
    {
        /** @var Claim $locked */
        $locked = Claim::query()->whereKey($claim->id)->lockForUpdate()->firstOrFail();

        return $locked;
    }
}
