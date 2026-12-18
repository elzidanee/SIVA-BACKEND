<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Enums\ClaimStatus;
use App\Models\Claim;
use App\Support\SeedChecksum;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * demo:reset and seed determinism (PRD 16.6, 18). These tests rebuild the schema, so they do not
 * run inside a rolled-back transaction: identity sequences are not rolled back, and ids must start
 * from 1 for two seeds to match. The schema is left migrated and empty for the next test.
 */
final class DemoResetTest extends TestCase
{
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

    public function test_two_resets_give_the_same_data_and_keep_recorded_llm_answers(): void
    {
        config(['siva.demo.allow_reset' => true]);

        $this->artisan('demo:reset', ['--force' => true])->assertSuccessful();
        $first = app(SeedChecksum::class)->compute();

        // Demo activity: a decision-like change, a protected-table row and a recorded LLM answer.
        Claim::query()->where('claim_no', 'CL-0063')->update(['status' => 'released', 'locked_at' => now()]);
        DB::table('llm_cache')->insert(['key_hash' => str_repeat('a', 64), 'response' => json_encode(['content' => '{}', 'model' => 'uji'])]);
        $this->assertGreaterThan(0, DB::table('audit_log')->count());

        $this->artisan('demo:reset', ['--force' => true])->assertSuccessful();

        $second = app(SeedChecksum::class)->compute();
        $this->assertSame($first['tables'], $second['tables']);
        $this->assertSame($first['checksum'], $second['checksum']);
        $this->assertSame(300, $second['tables']['claims']['rows']);
        $this->assertSame(1, DB::table('llm_cache')->count());
        $this->assertSame(ClaimStatus::Cleared, Claim::query()->where('claim_no', 'CL-0063')->sole()->status);
    }
}
