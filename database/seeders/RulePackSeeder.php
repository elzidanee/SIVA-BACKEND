<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\RulePack;
use Illuminate\Database\Seeder;

/**
 * Rule pack v0 (PRD 9.2). Weights and parameters are fictitious simulation values.
 */
final class RulePackSeeder extends Seeder
{
    /**
     * @var array<string, array{name: string, weight: int, params: array<string, mixed>}>
     */
    public const RULES = [
        'R01' => ['name' => 'Klaim duplikat', 'weight' => 30, 'params' => ['max_days' => 1, 'max_amount_pct' => '1.0', 'same_day_amount_pct' => '0.5']],
        'R02' => ['name' => 'Item ganda', 'weight' => 15, 'params' => []],
        'R03' => ['name' => 'Pemecahan episode', 'weight' => 25, 'params' => ['max_gap_hours' => 24, 'high_severity_gap_hours' => 6]],
        'R04' => ['name' => 'Tarif di atas referensi', 'weight' => 15, 'params' => ['severity_bands' => [['1.2', 1], ['1.5', 2], ['2', 3], ['3', 4]]]],
        'R05' => ['name' => 'Total di atas pembanding', 'weight' => 15, 'params' => ['min_peers' => 10, 'severity_bands' => [['99.5', 5], ['98', 4], ['95', 3]]]],
        'R06' => ['name' => 'Lama rawat janggal', 'weight' => 15, 'params' => ['severity_bands' => [['0.5', 2], ['1', 3], ['2', 4]], 'severity_below_min' => 2]],
        'R07' => ['name' => 'Tindakan tidak cocok diagnosis', 'weight' => 20, 'params' => []],
        'R08' => ['name' => 'Item tanpa indikasi', 'weight' => 10, 'params' => ['severity_bands' => [['0.05', 1], ['0.15', 2], ['0.30', 3], ['0.50', 4]]]],
        'R09' => ['name' => 'Dokumen tidak lengkap', 'weight' => 10, 'params' => ['severity_resume_medis' => 3, 'severity_hasil_penunjang' => 2]],
        'R10' => ['name' => 'Tanggal tidak konsisten', 'weight' => 20, 'params' => []],
        'R11' => ['name' => 'Rawat ulang cepat', 'weight' => 10, 'params' => ['max_days' => 30, 'high_severity_days' => 7]],
        'R12' => ['name' => 'Kode tidak valid', 'weight' => 15, 'params' => []],
    ];

    public function run(): void
    {
        $version = (string) config('siva.active_rule_pack_version');

        RulePack::query()->where('version', '!=', $version)->update(['active' => false]);

        $pack = RulePack::query()->updateOrCreate(
            ['version' => $version],
            ['name' => "Paket aturan {$version} (simulasi fiktif)", 'active' => true],
        );

        foreach (self::RULES as $code => $rule) {
            $pack->rules()->updateOrCreate(['code' => $code], [...$rule, 'enabled' => true]);
        }
    }
}
