<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Approval\AuditLog;
use App\Enums\Ability;
use App\Http\Controllers\Controller;
use App\Http\Requests\AuditIndexRequest;
use App\Http\Resources\AuditLogEntryResource;
use App\Http\Resources\PaginatedResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

final class AuditController extends Controller
{
    /**
     * The audit log, newest first, filterable by event and subject.
     */
    public function index(AuditIndexRequest $request, AuditLog $auditLog): JsonResponse
    {
        Gate::authorize(Ability::ViewAudit->value);

        /** @var array{event?: string|null, subject_type?: string|null, subject_id?: string|null} $filters */
        $filters = $request->safe()->only(['event', 'subject_type', 'subject_id']);

        /** @body array{data: list<AuditLogEntryResource>, meta: array{page: int, per_page: int, total: int}} */
        return PaginatedResponse::make(
            $auditLog->paginate($filters, (int) $request->integer('page', 1), (int) $request->integer('per_page', 20)),
            AuditLogEntryResource::class,
            $request,
        );
    }

    /**
     * Recompute the audit hash chain: {valid, checked, first_bad_seq}.
     */
    public function verify(AuditLog $auditLog): JsonResponse
    {
        Gate::authorize(Ability::ViewAudit->value);

        /** @body array{valid: bool, checked: int, first_bad_seq: int|null} */
        return new JsonResponse($auditLog->verify());
    }
}
