<?php

declare(strict_types=1);

namespace Tests\Feature\Audit;

use App\Approval\AuditLog;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * GET /audit (PRD 14.2): the paginated audit log for supervisors and admins.
 */
final class AuditIndexTest extends TestCase
{
    use RefreshDatabase;

    private function seedEntries(): void
    {
        $auditLog = app(AuditLog::class);
        $auditLog->append('run.started', 'system', null, 'claim', 17, ['run_id' => 1]);
        $auditLog->append('proposal.created', 'agent', 1, 'claim', 17, ['proposal_id' => 3]);
        $auditLog->append('run.started', 'system', null, 'claim', 42, ['run_id' => 2]);
    }

    public function test_verifiers_cannot_read_the_audit_log(): void
    {
        $this->actingAs(User::factory()->create(), 'sanctum')
            ->getJson('/api/v1/audit')
            ->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN');
    }

    public function test_supervisors_get_the_newest_entries_first(): void
    {
        $this->seedEntries();

        $response = $this->actingAs(User::factory()->role(UserRole::Supervisor)->create(), 'sanctum')
            ->getJson('/api/v1/audit?per_page=2')
            ->assertOk()
            ->assertJsonPath('meta', ['page' => 1, 'per_page' => 2, 'total' => 3])
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.seq', 3)
            ->assertJsonPath('data.1.seq', 2)
            ->assertJsonPath('data.1.event', 'proposal.created')
            ->assertJsonPath('data.1.actor_type', 'agent')
            ->assertJsonPath('data.1.actor_id', 1)
            ->assertJsonPath('data.1.subject_type', 'claim')
            ->assertJsonPath('data.1.subject_id', '17')
            ->assertJsonPath('data.1.payload', ['proposal_id' => 3]);

        $first = $response->json('data.1');
        $second = $response->json('data.0');
        $this->assertSame($first['hash'], $second['prev_hash']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{6}Z$/', $second['created_at']);
    }

    public function test_entries_filter_by_event_and_subject(): void
    {
        $this->seedEntries();
        $admin = User::factory()->role(UserRole::Admin)->create();

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/audit?event=run.started')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/audit?subject_type=claim&subject_id=17')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.event', 'proposal.created');
    }

    public function test_invalid_filters_are_rejected(): void
    {
        $supervisor = User::factory()->role(UserRole::Supervisor)->create();

        $this->actingAs($supervisor, 'sanctum')
            ->getJson('/api/v1/audit?per_page=101')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('per_page');

        $this->actingAs($supervisor, 'sanctum')
            ->getJson('/api/v1/audit?subject_id=17')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('subject_type');
    }
}
