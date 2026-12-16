<?php

declare(strict_types=1);

namespace Tests\Feature\Audit;

use App\Approval\AuditLog;
use App\Enums\UserRole;
use App\Models\AuditLogEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_entries_form_a_hash_chain(): void
    {
        $auditLog = app(AuditLog::class);

        $first = $auditLog->append('test.one', 'system', null, 'claim', 1, ['amount' => '10.00']);
        $second = $auditLog->append('test.two', 'user', 7, 'claim', 1, []);

        $this->assertSame(1, $first->seq);
        $this->assertSame(AuditLog::GENESIS_HASH, $first->prev_hash);
        $this->assertSame(2, $second->seq);
        $this->assertSame($first->hash, $second->prev_hash);
        $this->assertSame(['valid' => true, 'checked' => 2, 'first_bad_seq' => null], $auditLog->verify());
    }

    public function test_tampered_entry_is_detected_by_the_command_and_the_endpoint(): void
    {
        $auditLog = app(AuditLog::class);
        $auditLog->append('test.one', 'system', null, 'claim', 1, ['action' => 'hold']);
        $auditLog->append('test.two', 'system', null, 'claim', 1, []);
        $auditLog->append('test.three', 'system', null, 'claim', 1, []);

        $this->tamper(fn () => DB::table('audit_log')->where('seq', 2)->update(['payload' => json_encode(['changed' => true])]));

        $this->assertSame(['valid' => false, 'checked' => 1, 'first_bad_seq' => 2], $auditLog->verify());
        $this->artisan('audit:verify')->assertFailed();

        $this->actingAs(User::factory()->role(UserRole::Supervisor)->create(), 'sanctum')
            ->getJson('/api/v1/audit/verify')
            ->assertOk()
            ->assertExactJson(['valid' => false, 'checked' => 1, 'first_bad_seq' => 2]);
    }

    public function test_deleted_entry_breaks_the_chain(): void
    {
        $auditLog = app(AuditLog::class);
        $auditLog->append('test.one', 'system', null, 'claim', 1, []);
        $auditLog->append('test.two', 'system', null, 'claim', 1, []);
        $auditLog->append('test.three', 'system', null, 'claim', 1, []);

        $this->tamper(fn () => DB::table('audit_log')->where('seq', 2)->delete());

        $this->assertSame(['valid' => false, 'checked' => 1, 'first_bad_seq' => 3], $auditLog->verify());
    }

    public function test_verify_endpoint_is_for_supervisors_and_admins(): void
    {
        $this->actingAs(User::factory()->create(), 'sanctum')
            ->getJson('/api/v1/audit/verify')
            ->assertForbidden()
            ->assertJsonPath('code', 'FORBIDDEN');

        $this->artisan('audit:verify')->assertSuccessful();
    }

    public function test_login_is_audited(): void
    {
        $user = User::factory()->create(['email' => 'verifier@siva.test', 'password' => 'benar']);

        $this->postJson('/api/v1/auth/login', ['email' => 'verifier@siva.test', 'password' => 'benar'])->assertOk();

        $entry = AuditLogEntry::query()->where('event', 'auth.login')->sole();
        $this->assertSame($user->id, (int) $entry->actor_id);
        $this->assertSame(['role' => 'verifier'], $entry->payload);
    }

    /**
     * Simulates an attacker with direct database access by briefly disabling the insert-only trigger.
     */
    private function tamper(callable $change): void
    {
        DB::statement('ALTER TABLE audit_log DISABLE TRIGGER audit_log_insert_only');
        $change();
        DB::statement('ALTER TABLE audit_log ENABLE TRIGGER audit_log_insert_only');
    }
}
