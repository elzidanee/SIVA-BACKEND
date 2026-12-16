<?php

declare(strict_types=1);

namespace App\Domain\Claims;

use App\Models\Claim;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * The claim work queue (PRD 14.2): filter by lane, status and claim number, sort by priority by default.
 */
final class ClaimQuery
{
    /**
     * @param  array{lane?: string|null, status?: string|null, q?: string|null, sort?: string|null}  $filters
     * @return LengthAwarePaginator<int, Claim>
     */
    public function paginate(array $filters, int $page, int $perPage): LengthAwarePaginator
    {
        $query = Claim::query()->with('provider');

        if (($filters['lane'] ?? null) !== null) {
            $query->where('lane', $filters['lane']);
        }

        if (($filters['status'] ?? null) !== null) {
            $query->where('status', $filters['status']);
        }

        if (($filters['q'] ?? null) !== null && $filters['q'] !== '') {
            $query->where('claim_no', 'ilike', '%'.addcslashes($filters['q'], '%_\\').'%');
        }

        match ($filters['sort'] ?? 'priority') {
            'claim_no' => $query->orderBy('claim_no'),
            'created_at' => $query->orderByDesc('created_at')->orderBy('id'),
            'total_amount' => $query->orderByDesc('total_amount')->orderBy('id'),
            default => $query->orderByDesc('priority_score')->orderBy('id'),
        };

        return $query->paginate($perPage, ['*'], 'page', $page);
    }
}
