<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\ClaimStatus;
use App\Jobs\TriageClaim;
use App\Models\Claim;
use Illuminate\Database\Seeder;

/**
 * Triages every imported claim in claim-number order, synchronously. Agent runs for lane B/C claims
 * go to the queue (run `php artisan queue:work` to process them).
 */
final class TriageSeeder extends Seeder
{
    public function run(): void
    {
        Claim::query()
            ->where('status', ClaimStatus::Imported)
            ->orderBy('claim_no')
            ->get(['id', 'version'])
            ->each(fn (Claim $claim) => TriageClaim::dispatchSync($claim->id, $claim->version));
    }
}
