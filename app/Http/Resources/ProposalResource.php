<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Proposal;
use App\Support\IsoTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Proposal
 */
final class ProposalResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'claim_id' => $this->claim_id,
            'kind' => $this->kind->value,
            'claim_version' => $this->claim_version,
            /** @var object Isi tergantung `kind`: lihat docs/PRD-API.md bagian 4.3. */
            'payload' => $this->payload,
            'payload_hash' => $this->payload_hash,
            'suggested_action' => $this->suggested_action?->value,
            'status' => $this->status->value,
            /** @var int Jumlah persetujuan tercatat (persetujuan ganda: 1 dari 2). */
            'approvals' => $this->approvals_count ?? $this->approvals()->count(),
            'expires_at' => IsoTime::format($this->expires_at),
            'created_by_type' => $this->created_by_type,
            'created_at' => IsoTime::format($this->created_at),
        ];
    }
}
