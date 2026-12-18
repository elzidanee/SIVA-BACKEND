<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\AuditLogEntry;
use App\Support\IsoTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One audit log entry with its hash-chain links, so a client can follow the chain itself.
 *
 * @mixin AuditLogEntry
 */
final class AuditLogEntryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'seq' => $this->seq,
            'event' => $this->event,
            'actor_type' => $this->actor_type,
            'actor_id' => $this->actor_id === null ? null : (int) $this->actor_id,
            'subject_type' => $this->subject_type,
            'subject_id' => $this->subject_id,
            /** @var object Rincian peristiwa; isinya tergantung `event`. */
            'payload' => $this->payload,
            'prev_hash' => $this->prev_hash,
            'hash' => $this->hash,
            'created_at' => IsoTime::formatMicro($this->created_at),
        ];
    }
}
