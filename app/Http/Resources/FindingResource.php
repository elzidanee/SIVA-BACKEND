<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Finding;
use App\Support\IsoTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Finding
 */
final class FindingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'rule_code' => $this->rule_code,
            'claim_version' => $this->claim_version,
            'severity' => $this->severity,
            'score' => $this->score,
            /** @var object `refs` (data pembanding), `values` (angka dari klaim), `claim_line_ids` (baris yang ditandai). */
            'evidence' => $this->evidence,
            'explanation' => $this->explanation,
            'run_id' => $this->run_id,
            'created_at' => IsoTime::format($this->created_at),
        ];
    }
}
