<?php

declare(strict_types=1);

namespace App\Agent\Memo;

use App\Enums\DecisionAction;
use App\Models\Claim;
use App\Models\Finding;
use Illuminate\Support\Collection;

/**
 * Deterministic review memo in Indonesian Markdown (PRD 10.8): Ringkasan, Temuan with [F-id]
 * references, Usulan from code, and Batasan. Every number comes from stored data.
 */
final class TemplateMemoWriter
{
    public const TEMPLATE_MARKER = '_Memo ini disusun dari templat deterministik._';

    /**
     * @param  Collection<int, Finding>  $findings
     */
    public function write(Claim $claim, Collection $findings, DecisionAction $suggestedAction): string
    {
        $lane = $claim->lane?->value ?? '-';
        $count = $findings->count();

        $summary = "Klaim {$claim->claim_no} (diagnosis {$claim->dx_code}, kelas {$claim->room_class}, total Rp{$claim->total_amount}) "
            ."memiliki skor {$claim->score} dan berada di lane {$lane}. ";
        $summary .= $count === 0
            ? 'Tidak ditemukan indikasi ketidakwajaran pada versi klaim ini.'
            : "Ditemukan {$count} indikasi ketidakwajaran yang perlu ditinjau.";

        $items = $count === 0
            ? ['- Tidak ada temuan.']
            : $findings->map(fn (Finding $finding): string => "- {$finding->rule_code}: {$finding->explanation} [F-{$finding->id}]")->all();

        $proposal = $suggestedAction === DecisionAction::Hold
            ? 'Usulan sistem: **hold** (tahan untuk ditinjau lebih lanjut).'
            : 'Usulan sistem: **release** (lepas ke penjamin).';

        return implode("\n", [
            '**Ringkasan**',
            '',
            $summary,
            '',
            '**Temuan**',
            '',
            ...$items,
            '',
            '**Usulan**',
            '',
            $proposal.' Keputusan akhir tetap dibuat oleh verifikator.',
            '',
            '**Batasan**',
            '',
            'Pemeriksaan memakai aturan, tarif, dan ambang simulasi fiktif. Memo ini bukan penilaian medis dan bukan kesimpulan akhir.',
            '',
            self::TEMPLATE_MARKER,
        ]);
    }
}
