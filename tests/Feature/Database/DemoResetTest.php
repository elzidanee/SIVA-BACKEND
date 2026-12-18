<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Enums\ClaimStatus;
use App\Jobs\ResetDemo;
use App\Models\AuditLogEntry;
use App\Models\Claim;
use App\Models\User;
use App\Support\SeedChecksum;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsClaims;
use Tests\TestCase;

/**
 * demo:reset and seed determinism (PRD 16.6, 18). These tests rebuild the schema, so they do not
 * run inside a rolled-back transaction: identity sequences are not rolled back, and ids must start
 * from 1 for two seeds to match. The schema is left migrated and empty for the next test.
 */
final class DemoResetTest extends TestCase
{
    use BuildsClaims;

    protected function tearDown(): void
    {
        $this->artisan('migrate:fresh');

        parent::tearDown();
    }

    public function test_reset_is_refused_unless_allowed(): void
    {
        config(['siva.demo.allow_reset' => false]);

        $this->artisan('demo:reset', ['--force' => true])
            ->expectsOutputToContain('ALLOW_DEMO_RESET')
            ->assertFailed();
    }

    public function test_if_empty_leaves_existing_data_alone(): void
    {
        config(['siva.demo.allow_reset' => false]);
        $this->seedRulePack();
        $claim = $this->importClaim();

        $this->artisan('demo:reset', ['--if-empty' => true, '--force' => true])
            ->expectsOutputToContain('dilewati')
            ->assertSuccessful();

        $this->assertSame([$claim->id], Claim::query()->pluck('id')->all());
    }

    public function test_command_and_job_resets_give_the_same_data_and_keep_accounts_and_llm_answers(): void
    {
        // First boot of an empty database: --if-empty seeds even when resets are not allowed.
        config(['siva.demo.allow_reset' => false]);
        $this->artisan('demo:reset', ['--if-empty' => true, '--force' => true])->assertSuccessful();
        $first = app(SeedChecksum::class)->compute();
        $this->assertSame(300, $first['tables']['claims']['rows']);

        config(['siva.demo.allow_reset' => true]);

        // Demo activity: a decision-like change, a protected-table row and a recorded LLM answer.
        Claim::query()->where('claim_no', 'CL-0063')->update(['status' => 'released', 'locked_at' => now()]);
        DB::table('llm_cache')->insert(['key_hash' => str_repeat('a', 64), 'response' => json_encode(['content' => '{}', 'model' => 'uji'])]);
        $this->assertGreaterThan(0, DB::table('audit_log')->count());

        // A signed-in admin and a job queued for the old data.
        $admin = User::query()->where('email', 'admin@siva.test')->sole();
        $token = $admin->createToken('uji')->accessToken;
        DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => time(), 'created_at' => time()]);

        // The second reset goes through the job behind POST /admin/demo/reset.
        app()->call([new ResetDemo($admin->id), 'handle']);

        $second = app(SeedChecksum::class)->compute();
        $this->assertSame($first['tables'], $second['tables']);
        $this->assertSame($first['checksum'], $second['checksum']);
        $this->assertSame(300, $second['tables']['claims']['rows']);
        $this->assertSame(1, DB::table('llm_cache')->count());
        $this->assertSame(ClaimStatus::Cleared, Claim::query()->where('claim_no', 'CL-0063')->sole()->status);

        // Accounts and their tokens survive; jobs that point at the old data do not.
        $this->assertSame($admin->id, User::query()->where('email', 'admin@siva.test')->sole()->id);
        $this->assertTrue(DB::table('personal_access_tokens')->where('id', $token->id)->exists());
        $this->assertSame(0, DB::table('jobs')->count());

        // The audit log starts over and records who asked for the reset.
        $reset = AuditLogEntry::query()->where('event', 'demo.reset')->sole();
        $this->assertSame('user', $reset->actor_type);
        $this->assertSame($admin->id, (int) $reset->actor_id);
        // Taken inside the reset transaction, before queued agent runs (run inline by the sync
        // test queue at commit) touch the data; so it is the seed checksum, not $second's.
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $reset->payload['checksum']);
        $this->assertSame(300, $reset->payload['claims']);
    }
}
