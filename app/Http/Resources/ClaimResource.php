<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Claim;
use App\Support\IsoTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Claim list element (PRD 14.3). Money as two-decimal strings, times as ISO 8601 UTC.
 *
 * @mixin Claim
 */
final class ClaimResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'claim_no' => $this->claim_no,
            'dx_code' => $this->dx_code,
            'provider' => [
                'id' => $this->provider->id,
                'code' => $this->provider->code,
                'class' => $this->provider->class,
            ],
            'admission_date' => IsoTime::date($this->admission_date),
            'discharge_date' => IsoTime::date($this->discharge_date),
            'room_class' => $this->room_class,
            'total_amount' => $this->total_amount,
            'status' => $this->status->value,
            'lane' => $this->lane?->value,
            'score' => $this->score,
            'priority_score' => $this->priority_score,
            'sampled' => $this->sampled,
            'version' => $this->version,
            'locked_at' => IsoTime::format($this->locked_at),
            'created_at' => IsoTime::format($this->created_at),
        ];
    }
}
