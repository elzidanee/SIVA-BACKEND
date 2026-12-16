<?php

declare(strict_types=1);

namespace App\Agent\Clarification;

use App\Enums\DocType;
use App\Models\Claim;

/**
 * Deterministic clarification message (PRD 10.6): the template used when no LLM draft is available
 * or a draft fails validation. At most 600 characters, no personal data.
 */
final class ClarificationMessageWriter
{
    public const MAX_LENGTH = 600;

    private const LABELS = [
        'resume_medis' => 'resume medis',
        'hasil_penunjang' => 'hasil pemeriksaan penunjang',
        'surat_rujukan' => 'surat rujukan',
        'lainnya' => 'dokumen pendukung lainnya',
    ];

    /**
     * @param  list<DocType>  $docTypes
     */
    public function template(Claim $claim, array $docTypes): string
    {
        $labels = array_map(fn (DocType $type): string => self::LABELS[$type->value] ?? $type->value, $docTypes);

        return mb_substr(
            "Yth. Tim casemix faskes,\n\nUntuk melengkapi verifikasi pra-klaim {$claim->claim_no}, mohon kirimkan: "
            .implode(', ', $labels).'. Dokumen ini wajib untuk klaim rawat inap dan belum kami terima.'
            ."\n\nTerima kasih.",
            0,
            self::MAX_LENGTH,
        );
    }
}
