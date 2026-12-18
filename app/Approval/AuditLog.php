<?php

declare(strict_types=1);

namespace App\Approval;

use App\Models\AuditLogEntry;
use App\Support\CanonicalJson;
use App\Support\IsoTime;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Hash-chained, append-only audit log (PRD 11.5). The only writer of `audit_log`.
 */
final class AuditLog
{
    private const ADVISORY_LOCK_KEY = 7001;

    public const GENESIS_HASH = '0000000000000000000000000000000000000000000000000000000000000000';

    /**
     * @param  array<string, mixed>  $payload
     */
    public function append(
        string $event,
        string $actorType,
        ?int $actorId,
        string $subjectType,
        string|int|null $subjectId,
        array $payload = [],
    ): AuditLogEntry {
        return DB::transaction(function () use ($event, $actorType, $actorId, $subjectType, $subjectId, $payload): AuditLogEntry {
            DB::select('select pg_advisory_xact_lock(?)', [self::ADVISORY_LOCK_KEY]);

            /** @var AuditLogEntry|null $last */
            $last = AuditLogEntry::query()->orderByDesc('seq')->first();

            $fields = [
                'seq' => $last === null ? 1 : $last->seq + 1,
                'actor_type' => $actorType,
                'actor_id' => $actorId,
                'event' => $event,
                'subject_type' => $subjectType,
                'subject_id' => $subjectId === null ? null : (string) $subjectId,
                'payload' => $payload,
            ];
            $prevHash = $last === null ? self::GENESIS_HASH : $last->hash;
            $createdAt = CarbonImmutable::now('UTC');

            return AuditLogEntry::query()->create([
                ...$fields,
                'prev_hash' => $prevHash,
                'hash' => self::computeHash($prevHash, $fields, $createdAt),
                'created_at' => $createdAt,
            ]);
        });
    }

    /**
     * Entries newest first, for GET /audit.
     *
     * @param  array{event?: string|null, subject_type?: string|null, subject_id?: string|null}  $filters
     * @return LengthAwarePaginator<int, AuditLogEntry>
     */
    public function paginate(array $filters, int $page, int $perPage): LengthAwarePaginator
    {
        $query = AuditLogEntry::query()->orderByDesc('seq');

        if (($filters['event'] ?? null) !== null) {
            $query->where('event', $filters['event']);
        }

        if (($filters['subject_type'] ?? null) !== null) {
            $query->where('subject_type', $filters['subject_type']);
        }

        if (($filters['subject_id'] ?? null) !== null) {
            $query->where('subject_id', $filters['subject_id']);
        }

        return $query->paginate($perPage, ['*'], 'page', $page);
    }

    /**
     * Recomputes the whole chain in order (PRD 11.5).
     *
     * @return array{valid: bool, checked: int, first_bad_seq: int|null}
     */
    public function verify(): array
    {
        $checked = 0;
        $expectedPrevHash = self::GENESIS_HASH;
        $expectedSeq = 1;

        foreach (AuditLogEntry::query()->orderBy('seq')->lazy(500) as $entry) {
            $fields = [
                'seq' => $entry->seq,
                'actor_type' => $entry->actor_type,
                'actor_id' => $entry->actor_id === null ? null : (int) $entry->actor_id,
                'event' => $entry->event,
                'subject_type' => $entry->subject_type,
                'subject_id' => $entry->subject_id,
                'payload' => $entry->payload,
            ];

            $isIntact = $entry->seq === $expectedSeq
                && $entry->prev_hash === $expectedPrevHash
                && hash_equals($entry->hash, self::computeHash($entry->prev_hash, $fields, $entry->created_at));

            if (! $isIntact) {
                return ['valid' => false, 'checked' => $checked, 'first_bad_seq' => $entry->seq];
            }

            $checked++;
            $expectedSeq++;
            $expectedPrevHash = $entry->hash;
        }

        return ['valid' => true, 'checked' => $checked, 'first_bad_seq' => null];
    }

    /**
     * @param  array{seq: int, actor_type: string, actor_id: int|null, event: string, subject_type: string, subject_id: string|null, payload: array<string, mixed>}  $fields
     */
    private static function computeHash(string $prevHash, array $fields, \DateTimeInterface $createdAt): string
    {
        return hash('sha256', $prevHash.CanonicalJson::encode([
            ...$fields,
            'created_at' => IsoTime::formatMicro($createdAt),
        ]));
    }
}
