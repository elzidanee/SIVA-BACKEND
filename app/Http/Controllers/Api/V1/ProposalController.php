<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Approval\ProposalService;
use App\Enums\Ability;
use App\Enums\ReasonCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\ApproveProposalRequest;
use App\Models\Decision;
use App\Models\Proposal;
use App\Models\User;
use App\Support\IsoTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

final class ProposalController extends Controller
{
    /**
     * Sign an approval and execute the proposal through the DecisionGate. A large release that still
     * needs its second approval answers 202 pending_second_approval.
     */
    public function approve(ApproveProposalRequest $request, Proposal $proposal, ProposalService $proposals): JsonResponse
    {
        Gate::authorize(Ability::ApproveProposal->value);

        /** @var User $user */
        $user = $request->user();
        $reasonCode = $request->filled('reason_code') ? ReasonCode::from($request->string('reason_code')->toString()) : null;
        $reasonText = $request->filled('reason_text') ? $request->string('reason_text')->toString() : null;

        $result = $proposals->approve($proposal, $user, $request->string('action')->toString(), $reasonCode, $reasonText);

        if ($result->isPendingSecondApproval()) {
            return new JsonResponse([
                'status' => 'pending_second_approval',
                'approvals' => $result->approvals,
                'required' => $result->requiredApprovals,
            ], 202);
        }

        return new JsonResponse([
            'proposal' => ['id' => $result->proposal->id, 'status' => $result->proposal->status->value],
            'decision' => $result->decision === null ? null : [
                'id' => $result->decision->id,
                'action' => $result->decision->action->value,
                'claim_version' => $result->decision->claim_version,
                'decided_at' => IsoTime::format($result->decision->decided_at),
            ],
            'released_claim_ids' => array_map(fn (Decision $decision): int => $decision->claim_id, $result->batchDecisions),
            'claim' => $result->claim === null ? null : [
                'id' => $result->claim->id,
                'status' => $result->claim->status->value,
                'locked_at' => IsoTime::format($result->claim->locked_at),
            ],
        ]);
    }
}
