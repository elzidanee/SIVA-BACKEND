<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Claims\ClaimImporter;
use App\Enums\DocStatus;
use App\Enums\LineCategory;
use App\Jobs\TriageClaim;
use App\Models\ClaimDocument;
use App\Models\Member;
use App\Models\Provider;
use Database\Seeders\DemoUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsClaims;
use Tests\TestCase;

/**
 * M1 acceptance (PRD 17): import an anomalous claim → triage → lane B → agent → decision proposal →
 * verifier holds → claim locked → a second decision is refused → audit chain valid.
 */
final class EndToEndVerticalSliceTest extends TestCase
{
    use BuildsClaims, RefreshDatabase;

    public function test_anomalous_claim_goes_from_import_to_a_locked_human_decision(): void
    {
        $this->seedRulePack();
        $this->seed(DemoUserSeeder::class);
        $this->tariff('IT001', 'K2', '300000.00', '390000.00');
        $this->tariff('IT010', 'K2', '80000.00', '100000.00');

        // Import: one medicine line priced at 2.4× max_ref (R04 severity 4).
        $claim = app(ClaimImporter::class)->import([
            'claim_no' => 'CL-E2E1',
            'member_id' => Member::factory()->create()->id,
            'provider_id' => Provider::factory()->create()->id,
            'admission_date' => '2026-11-02',
            'discharge_date' => '2026-11-05',
            'dx_code' => 'DX007',
            'room_class' => 'K2',
        ], [
            ['item_code' => 'IT001', 'category' => LineCategory::Kamar, 'description' => 'Kamar', 'qty' => 3, 'unit_price' => '300000', 'performed_at' => '2026-11-02 09:00:00'],
            ['item_code' => 'IT010', 'category' => LineCategory::Obat, 'description' => 'Obat', 'qty' => 1, 'unit_price' => '240000', 'performed_at' => '2026-11-03 09:00:00'],
        ]);
        ClaimDocument::query()->where('claim_id', $claim->id)->update(['status' => DocStatus::Received->value, 'content_text' => 'Resume sintetis.']);

        // Triage, then the agent runs (sync queue in tests).
        TriageClaim::dispatchSync($claim->id, $claim->version);

        $verifierToken = $this->login('verifier@siva.test');

        $detail = $this->withToken($verifierToken)->getJson("/api/v1/claims/{$claim->id}")->assertOk();
        $detail->assertJsonPath('lane', 'B')
            ->assertJsonPath('status', 'ready_for_review')
            ->assertJsonPath('score', 12)
            ->assertJsonPath('findings.0.rule_code', 'R04')
            ->assertJsonPath('findings.0.severity', 4)
            ->assertJsonPath('latest_run.status', 'completed')
            ->assertJsonCount(1, 'open_proposals')
            ->assertJsonPath('open_proposals.0.kind', 'decision')
            ->assertJsonPath('open_proposals.0.suggested_action', 'release');
        $proposalId = $detail->json('open_proposals.0.id');

        // The queue lists it in lane B.
        $this->withToken($verifierToken)->getJson('/api/v1/claims?lane=B')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.claim_no', 'CL-E2E1');

        // The verifier overrides the suggestion and holds the claim.
        $this->withToken($verifierToken)->postJson("/api/v1/proposals/{$proposalId}/approve", [
            'action' => 'hold',
            'reason_code' => 'PRICE_MISMATCH',
            'reason_text' => 'Harga obat jauh di atas tarif referensi.',
        ])->assertOk()
            ->assertJsonPath('claim.status', 'held')
            ->assertJsonPath('decision.action', 'hold');

        $this->withToken($verifierToken)->getJson("/api/v1/claims/{$claim->id}")
            ->assertJsonPath('decision.action', 'hold')
            ->assertJsonPath('decision.reason_code', 'PRICE_MISMATCH')
            ->assertJsonPath('open_proposals', []);
        $this->assertNotNull($claim->refresh()->locked_at);

        // A second decision on the same claim is refused.
        $this->withToken($verifierToken)->postJson("/api/v1/proposals/{$proposalId}/approve", ['action' => 'release'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'PROPOSAL_NOT_OPEN');

        // The audit chain is intact.
        $this->withToken($this->login('supervisor@siva.test'))->getJson('/api/v1/audit/verify')
            ->assertOk()
            ->assertJsonPath('valid', true)
            ->assertJsonPath('first_bad_seq', null);
        $this->artisan('audit:verify')->assertSuccessful();
    }

    private function login(string $email): string
    {
        $this->app['auth']->forgetGuards();

        return (string) $this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => 'demo-password-test'])
            ->assertOk()
            ->json('token');
    }
}
