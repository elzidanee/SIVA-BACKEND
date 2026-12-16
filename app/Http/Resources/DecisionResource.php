<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Decision;
use App\Support\IsoTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Decision
 */
final class DecisionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'action' => $this->action->value,
            'claim_version' => $this->claim_version,
            'reason_code' => $this->reason_code,
            'reason_text' => $this->reason_text,
            'decided_at' => IsoTime::format($this->decided_at),
        ];
    }
}
