<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Approval\AuditLog;
use App\Enums\Ability;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

final class AuditController extends Controller
{
    /**
     * Recompute the audit hash chain: {valid, checked, first_bad_seq}.
     */
    public function verify(AuditLog $auditLog): JsonResponse
    {
        Gate::authorize(Ability::ViewAudit->value);

        return new JsonResponse($auditLog->verify());
    }
}
