<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Enums\DocStatus;
use App\Models\Claim;
use App\Models\ClaimDocument;
use App\Models\ClaimLine;
use App\Support\Exceptions\ClaimLockedException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ClaimLockTest extends TestCase
{
    use RefreshDatabase;

    public function test_unlocked_claim_can_be_updated_and_locked(): void
    {
        $claim = Claim::factory()->create();

        $claim->update(['score' => 10, 'locked_at' => now()]);

        $this->assertTrue($claim->fresh()?->isLocked());
    }

    public function test_locked_claim_cannot_be_updated(): void
    {
        $claim = Claim::factory()->locked()->create();

        $this->expectException(ClaimLockedException::class);

        $claim->update(['score' => 99]);
    }

    public function test_locked_claim_cannot_be_deleted(): void
    {
        $claim = Claim::factory()->locked()->create();

        $this->expectException(ClaimLockedException::class);

        $claim->delete();
    }

    public function test_lines_of_a_locked_claim_cannot_be_added_or_changed(): void
    {
        $claim = Claim::factory()->create();
        $line = ClaimLine::factory()->for($claim)->create();
        $claim->update(['locked_at' => now()]);

        try {
            $line->update(['qty' => 5]);
            $this->fail('Baris klaim terkunci seharusnya tidak bisa diubah.');
        } catch (ClaimLockedException) {
        }

        $this->expectException(ClaimLockedException::class);
        ClaimLine::factory()->for($claim)->create();
    }

    public function test_documents_of_a_locked_claim_cannot_be_received(): void
    {
        $claim = Claim::factory()->create();
        $document = ClaimDocument::factory()->for($claim)->create();
        $claim->update(['locked_at' => now()]);

        $this->expectException(ClaimLockedException::class);

        $document->update(['status' => DocStatus::Received, 'received_at' => now()]);
    }

    public function test_locked_exception_maps_to_claim_locked_code(): void
    {
        $exception = ClaimLockedException::forClaim(7);

        $this->assertSame('CLAIM_LOCKED', $exception->errorCode());
        $this->assertSame(409, $exception->status());
    }
}
