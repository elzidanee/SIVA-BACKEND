<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Claims\ClaimImporter;
use App\Enums\DocStatus;
use App\Enums\LineCategory;
use App\Models\Claim;
use App\Models\ClaimDocument;
use App\Models\Member;
use App\Models\Provider;
use App\Models\RefTariff;
use Database\Seeders\RulePackSeeder;

/**
 * Builds small, explicit claims for rule, triage, agent and approval tests.
 */
trait BuildsClaims
{
    protected function seedRulePack(): void
    {
        $this->seed(RulePackSeeder::class);
    }

    protected function tariff(string $itemCode, string $roomClass, string $median, string $maxRef): void
    {
        RefTariff::query()->insert([
            'item_code' => $itemCode,
            'room_class' => $roomClass,
            'median' => $median,
            'max_ref' => $maxRef,
        ]);
    }

    /**
     * Imports a claim and, unless told otherwise, marks every required document received.
     *
     * @param  array<string, mixed>  $attributes
     * @param  list<array<string, mixed>>|null  $lines
     */
    protected function importClaim(array $attributes = [], ?array $lines = null, bool $receiveDocuments = true): Claim
    {
        static $sequence = 0;
        $sequence++;

        $claim = app(ClaimImporter::class)->import([
            'claim_no' => sprintf('CL-X%04d', $sequence),
            'member_id' => $attributes['member_id'] ?? Member::factory()->create()->id,
            'provider_id' => $attributes['provider_id'] ?? Provider::factory()->create()->id,
            'admission_date' => '2026-11-02',
            'discharge_date' => '2026-11-05',
            'dx_code' => 'DX007',
            'room_class' => 'K2',
            ...$attributes,
        ], $lines ?? [
            ['item_code' => 'IT001', 'category' => LineCategory::Kamar, 'description' => 'Kamar', 'qty' => 3, 'unit_price' => '300000', 'performed_at' => '2026-11-02 09:00:00'],
            ['item_code' => 'IT010', 'category' => LineCategory::Obat, 'description' => 'Obat', 'qty' => 2, 'unit_price' => '50000', 'performed_at' => '2026-11-03 09:00:00'],
        ]);

        if ($receiveDocuments) {
            ClaimDocument::query()->where('claim_id', $claim->id)->update([
                'status' => DocStatus::Received->value,
                'content_text' => 'Dokumen sintetis.',
                'received_at' => now(),
            ]);
        }

        return $claim->refresh();
    }
}
