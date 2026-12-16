<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Claims\ClaimImporter;
use App\Domain\Rules\RuleEngine;
use App\Domain\Rules\RuleFinding;
use App\Enums\DocStatus;
use App\Enums\LineCategory;
use App\Models\Claim;
use App\Models\ClaimDocument;
use App\Models\Member;
use App\Models\Provider;
use App\Models\RefDiagnosis;
use App\Models\RefDxItem;
use App\Models\RefDxProcedure;
use App\Models\RefItem;
use App\Models\RefProcedure;
use App\Models\RefTariff;
use Database\Seeders\RulePackSeeder;

/**
 * Builds small, explicit claims for rule, triage, agent and approval tests.
 */
trait BuildsClaims
{
    /**
     * Seeds rule pack v0 and the minimal reference data the default claim lines need, so that a
     * claim built here triggers no rule unless a test makes it.
     */
    protected function seedRulePack(): void
    {
        $this->seed(RulePackSeeder::class);

        RefDiagnosis::query()->insert([
            ['code' => 'DX007', 'name' => 'Diagnosis uji 7', 'los_min' => 1, 'los_max' => 5],
            ['code' => 'DX008', 'name' => 'Diagnosis uji 8', 'los_min' => 2, 'los_max' => 6],
        ]);
        RefProcedure::query()->insert([
            ['code' => 'PR001', 'name' => 'Tindakan uji 1', 'category' => 'tindakan'],
            ['code' => 'PR002', 'name' => 'Tindakan uji 2', 'category' => 'tindakan'],
        ]);
        RefItem::query()->insert([
            ['code' => 'IT001', 'name' => 'Kamar uji', 'category' => 'kamar'],
            ['code' => 'IT010', 'name' => 'Obat uji A', 'category' => 'obat'],
            ['code' => 'IT011', 'name' => 'Obat uji B', 'category' => 'obat'],
            ['code' => 'IT012', 'name' => 'Obat uji C', 'category' => 'obat'],
            ['code' => 'IT045', 'name' => 'Penunjang uji', 'category' => 'penunjang'],
        ]);
        RefDxProcedure::query()->insert(['dx_code' => 'DX007', 'procedure_code' => 'PR001']);
        RefDxItem::query()->insert([
            ['dx_code' => 'DX007', 'item_code' => 'IT010'],
            ['dx_code' => 'DX007', 'item_code' => 'IT011'],
            ['dx_code' => 'DX007', 'item_code' => 'IT045'],
            ['dx_code' => 'DX008', 'item_code' => 'IT010'],
        ]);
    }

    /**
     * A single line for a claim built with importClaim().
     *
     * @return array<string, mixed>
     */
    protected function line(string $itemCode, LineCategory $category, int $qty, string $unitPrice, ?string $performedAt = '2026-11-03 09:00:00'): array
    {
        return [
            'item_code' => $itemCode,
            'category' => $category,
            'description' => "Baris {$itemCode}",
            'qty' => $qty,
            'unit_price' => $unitPrice,
            'performed_at' => $performedAt,
        ];
    }

    /**
     * Runs one rule on a claim and returns its finding, or null.
     */
    protected function runRule(Claim $claim, string $code): ?RuleFinding
    {
        return app(RuleEngine::class)->runOnly($claim->refresh(), [$code])[0]->finding ?? null;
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
