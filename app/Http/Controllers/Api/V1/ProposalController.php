<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Approval\ProposalService;
use App\Enums\Ability;
use App\Enums\ClaimStatus;
use App\Enums\DecisionAction;
use App\Enums\ProposalStatus;
use App\Enums\ReasonCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\ApproveProposalRequest;
use App\Models\Decision;
use App\Models\Proposal;
use App\Models\User;
use App\Support\Exceptions\ClaimLockedException;
use App\Support\Exceptions\ProposalExpiredException;
use App\Support\Exceptions\ProposalNotOpenException;
use App\Support\Exceptions\StaleProposalException;
use App\Support\Exceptions\TamperedException;
use App\Support\IsoTime;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

final class ProposalController extends Controller
{
    /**
     * Sign an approval and execute the proposal through the DecisionGate. A large release that still
     * needs its second approval answers 202 pending_second_approval.
     *
     * @throws ProposalNotOpenException
     * @throws ProposalExpiredException
     * @throws ClaimLockedException
     * @throws StaleProposalException
     * @throws TamperedException
     * @throws AuthorizationException when the second approval is given by the same user or a verifier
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
            /**
             * @status 202
             *
             * @body array{status: 'pending_second_approval', approvals: int, required: int}
             */
            return new JsonResponse([
                'status' => 'pending_second_approval',
                'approvals' => $result->approvals,
                'required' => $result->requiredApprovals,
            ], 202);
        }

        /**
         * @body array{
         *     proposal: array{id: int, status: ProposalStatus},
         *     decision: array{id: int, action: DecisionAction, claim_version: int, decided_at: string}|null,
         *     released_claim_ids: list<int>,
         *     claim: array{id: int, status: ClaimStatus, locked_at: string|null}|null,
         * }
         */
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
