<?php

declare(strict_types=1);

namespace Tests\Feature\Claims;

use App\Enums\ClaimStatus;
use App\Enums\Lane;
use App\Jobs\RunAgent;
use App\Jobs\TriageClaim;
use App\Models\Claim;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Support\BuildsClaims;
use Tests\TestCase;

final class ClaimApiTest extends TestCase
{
    use BuildsClaims, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRulePack();
        Queue::fake([RunAgent::class]);
        $this->actingAs(User::factory()->create(), 'sanctum');
    }

    public function test_claims_require_authentication(): void
    {
        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', '')->getJson('/api/v1/claims')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'UNAUTHENTICATED');
    }

    public function test_list_is_paginated_and_sorted_by_priority(): void
    {
        $low = $this->claim(['priority_score' => '10.00']);
        $high = $this->claim(['priority_score' => '96.40']);
        $this->claim(['priority_score' => '50.00']);

        $response = $this->getJson('/api/v1/claims?per_page=2')->assertOk();

        $response->assertJsonPath('meta', ['page' => 1, 'per_page' => 2, 'total' => 3]);
        $this->assertSame([$high->id], [$response->json('data.0.id')]);
        $this->assertNotContains($low->id, array_column($response->json('data'), 'id'));
        $response->assertJsonPath('data.0.priority_score', '96.40')
            ->assertJsonPath('data.0.total_amount', '1000000.00')
            ->assertJsonStructure(['data' => [['id', 'claim_no', 'dx_code', 'provider' => ['id', 'code', 'class'], 'admission_date', 'discharge_date', 'total_amount', 'status', 'lane', 'score', 'priority_score', 'sampled', 'version', 'locked_at', 'created_at']]]);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $response->json('data.0.created_at'));
    }

    public function test_list_filters_by_lane_status_and_claim_number(): void
    {
        $target = $this->claim(['lane' => Lane::B, 'status' => ClaimStatus::Investigating]);
        $this->claim(['lane' => Lane::A, 'status' => ClaimStatus::Cleared]);

        $this->getJson('/api/v1/claims?lane=B')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $target->id);
        $this->getJson('/api/v1/claims?status=cleared')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/claims?q='.$target->claim_no)->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $target->id);
    }

    public function test_invalid_filters_are_rejected(): void
    {
        $this->getJson('/api/v1/claims?lane=Z&per_page=500')
            ->assertUnprocessable()
            ->assertJsonPath('code', 'VALIDATION_FAILED')
            ->assertJsonValidationErrors(['lane', 'per_page']);
    }

    public function test_detail_includes_lines_documents_and_current_findings(): void
    {
        $claim = $this->importClaim(receiveDocuments: false);
        TriageClaim::dispatchSync($claim->id, $claim->version);

        $this->getJson("/api/v1/claims/{$claim->id}")
            ->assertOk()
            ->assertJsonPath('id', $claim->id)
            ->assertJsonPath('status', 'investigating')
            ->assertJsonCount(2, 'lines')
            ->assertJsonPath('documents.0.type', 'resume_medis')
            ->assertJsonPath('documents.0.status', 'required')
            ->assertJsonPath('findings.0.rule_code', 'R09')
            ->assertJsonPath('latest_run.status', 'queued')
            ->assertJsonPath('open_proposals', [])
            ->assertJsonPath('decision', null);
    }

    public function test_findings_endpoint_returns_current_findings_with_evidence(): void
    {
        $claim = $this->importClaim(receiveDocuments: false);
        TriageClaim::dispatchSync($claim->id, $claim->version);

        $this->getJson("/api/v1/claims/{$claim->id}/findings")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.rule_code', 'R09')
            ->assertJsonPath('data.0.severity', 3)
            ->assertJsonPath('data.0.evidence.values.missing_doc_types', ['resume_medis']);
    }

    public function test_unknown_claim_is_not_found(): void
    {
        $this->getJson('/api/v1/claims/999999')->assertNotFound()->assertJsonPath('code', 'NOT_FOUND');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function claim(array $attributes): Claim
    {
        $claim = $this->importClaim([], [
            ['item_code' => 'IT001', 'category' => 'kamar', 'description' => 'Kamar', 'qty' => 1, 'unit_price' => '1000000'],
        ]);
        $claim->forceFill($attributes)->save();

        return $claim;
    }
}
