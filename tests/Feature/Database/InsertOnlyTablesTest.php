<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Enums\ClaimStatus;
use App\Enums\DecisionAction;
use App\Enums\ProposalKind;
use App\Enums\ProposalStatus;
use App\Models\AuditLogEntry;
use App\Models\Claim;
use App\Models\Decision;
use App\Models\Proposal;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class InsertOnlyTablesTest extends TestCase
{
    use RefreshDatabase;

    public function test_decisions_reject_update(): void
    {
        $decision = $this->makeDecision();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('insert-only');

        DB::table('decisions')->where('id', $decision->id)->update(['action' => 'release']);
    }

    public function test_decisions_reject_delete(): void
    {
        $decision = $this->makeDecision();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('insert-only');

        DB::table('decisions')->where('id', $decision->id)->delete();
    }

    public function test_audit_log_rejects_update_and_delete(): void
    {
        $entry = AuditLogEntry::query()->create([
            'seq' => 1,
            'actor_type' => 'system',
            'event' => 'test.event',
            'subject_type' => 'none',
            'payload' => [],
            'prev_hash' => str_repeat('0', 64),
            'hash' => str_repeat('a', 64),
            'created_at' => now(),
        ]);

        foreach ([
            fn () => DB::table('audit_log')->where('id', $entry->id)->update(['event' => 'tampered']),
            fn () => DB::table('audit_log')->where('id', $entry->id)->delete(),
        ] as $attempt) {
            try {
                DB::transaction($attempt);
                $this->fail('Perubahan pada audit_log seharusnya ditolak.');
            } catch (QueryException $exception) {
                $this->assertStringContainsString('insert-only', $exception->getMessage());
            }
        }

        $this->assertSame('test.event', $entry->fresh()?->event);
    }

    private function makeDecision(): Decision
    {
        $claim = Claim::factory()->create(['status' => ClaimStatus::ReadyForReview]);
        $proposal = Proposal::query()->create([
            'claim_id' => $claim->id,
            'kind' => ProposalKind::Decision,
            'claim_version' => 1,
            'payload' => ['claim_id' => $claim->id],
            'payload_hash' => str_repeat('b', 64),
            'status' => ProposalStatus::Executed,
            'expires_at' => now()->addHour(),
            'created_by_type' => 'agent',
        ]);

        return Decision::query()->create([
            'claim_id' => $claim->id,
            'claim_version' => 1,
            'proposal_id' => $proposal->id,
            'action' => DecisionAction::Hold,
            'decided_at' => now(),
        ]);
    }
}
