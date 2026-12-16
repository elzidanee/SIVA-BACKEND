<?php

declare(strict_types=1);

namespace Tests\Feature\Evaluation;

use App\Domain\Claims\ClaimAssessor;
use App\Domain\Evaluation\Evaluator;
use App\Enums\LineCategory;
use App\Enums\UserRole;
use App\Jobs\ComputeEvaluation;
use App\Models\AuditLogEntry;
use App\Models\EvalRun;
use App\Models\GroundTruth;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Support\BuildsClaims;
use Tests\TestCase;

/**
 * eval:run and the evaluation endpoints (PRD 14.2, 16.5).
 */
final class EvaluationTest extends TestCase
{
    use BuildsClaims, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRulePack();
    }

    public function test_metrics_compare_findings_with_the_ground_truth(): void
    {
        // Caught R10 anomaly, missed R04 label (no tariff → no finding), one clean claim and one
        // false positive.
        $this->triagedClaim('2026-11-09 09:00:00', ['R10']);
        $this->triagedClaim('2026-11-03 09:00:00', ['R04']);
        $this->triagedClaim('2026-11-03 09:00:00', null);
        $this->triagedClaim('2026-11-09 09:00:00', null);

        $this->artisan('eval:run')->assertSuccessful()->expectsOutputToContain('KESELURUHAN');

        // jsonb does not keep key order, so the confusion arrays are compared without it.
        $metrics = EvalRun::query()->sole()->metrics;
        $this->assertEquals(['tp' => 1, 'fp' => 1, 'fn' => 1, 'tn' => 1, 'precision' => '0.5000', 'recall' => '0.5000', 'f1' => '0.5000'], $metrics['overall']);
        $this->assertEquals(['tp' => 1, 'fp' => 1, 'fn' => 0, 'tn' => 2, 'precision' => '0.5000', 'recall' => '1.0000', 'f1' => '0.6667'], $metrics['per_rule']['R10']);
        $this->assertEquals(['tp' => 0, 'fp' => 0, 'fn' => 1, 'tn' => 3, 'precision' => null, 'recall' => '0.0000', 'f1' => '0.0000'], $metrics['per_rule']['R04']);
        $this->assertSame(1, $metrics['missed_in_lane_a']);
        $this->assertSame(2, $metrics['labelled_claims']);
        $this->assertSame(Evaluator::NOTE, $metrics['note']);
        $this->assertSame(1, AuditLogEntry::query()->where('event', 'evaluation.completed')->count());
    }

    public function test_only_supervisors_see_and_only_admins_run_evaluations(): void
    {
        Queue::fake([ComputeEvaluation::class]);
        $verifier = User::factory()->create();
        $supervisor = User::factory()->role(UserRole::Supervisor)->create();
        $admin = User::factory()->role(UserRole::Admin)->create();

        $this->actingAs($verifier, 'sanctum')->getJson('/api/v1/evaluation/latest')->assertForbidden();
        $this->actingAs($supervisor, 'sanctum')->getJson('/api/v1/evaluation/latest')->assertNotFound();
        $this->actingAs($supervisor, 'sanctum')->postJson('/api/v1/evaluation/run')->assertForbidden();

        $this->actingAs($admin, 'sanctum')->postJson('/api/v1/evaluation/run')
            ->assertAccepted()
            ->assertExactJson(['status' => 'queued']);
        Queue::assertPushed(ComputeEvaluation::class, fn (ComputeEvaluation $job): bool => $job->requestedById === $admin->id);

        $this->artisan('eval:run')->assertSuccessful();
        $this->actingAs($supervisor, 'sanctum')->getJson('/api/v1/evaluation/latest')
            ->assertOk()
            ->assertJsonPath('rule_pack_version', EvalRun::query()->sole()->rule_pack_version)
            ->assertJsonStructure(['id', 'rule_pack_version', 'metrics' => ['overall', 'per_rule', 'missed_in_lane_a', 'agent', 'note'], 'created_at']);
        $this->getJson('/api/v1/dashboard/summary')->assertJsonPath('latest_evaluation.id', EvalRun::query()->sole()->id);
    }

    /**
     * @param  list<string>|null  $labels  ground-truth rule codes, null for a clean claim
     */
    private function triagedClaim(string $medicineGivenAt, ?array $labels): void
    {
        $claim = $this->importClaim(lines: [
            $this->line('IT001', LineCategory::Kamar, 3, '300000', '2026-11-02 09:00:00'),
            $this->line('IT010', LineCategory::Obat, 2, '50000', $medicineGivenAt),
        ]);
        app(ClaimAssessor::class)->triage($claim);

        if ($labels !== null) {
            GroundTruth::query()->insert(['claim_id' => $claim->id, 'anomaly_types' => json_encode($labels)]);
        }
    }
}
