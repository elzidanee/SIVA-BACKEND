<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Approval\ProposalService;
use App\Domain\Claims\LaneABatch;
use App\Enums\Ability;
use App\Enums\ProposalKind;
use App\Enums\ProposalStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\BatchReleaseRequest;
use App\Http\Resources\ClaimResource;
use App\Http\Resources\ProposalResource;
use App\Models\Claim;
use App\Models\Proposal;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class BatchController extends Controller
{
    /**
     * Lane A claims that may be released in a batch, the sampled ones that need individual review,
     * and the open batch proposal, if any.
     */
    public function laneA(Request $request, LaneABatch $batch): JsonResponse
    {
        $eligible = $batch->eligible()->with('provider')->get();
        $sampled = $batch->sampled()->with('provider')->get();
        $openProposal = Proposal::query()
            ->where('kind', ProposalKind::BatchRelease)
            ->where('status', ProposalStatus::Proposed)
            ->latest('id')
            ->first();

        /**
         * @body array{
         *     eligible: array{count: int, total_amount: string, claims: list<ClaimResource>},
         *     sampled: array{count: int, total_amount: string, claims: list<ClaimResource>},
         *     open_proposal: ProposalResource|null,
         * }
         */
        return new JsonResponse([
            'eligible' => $this->group($request, $eligible),
            'sampled' => $this->group($request, $sampled),
            'open_proposal' => $openProposal === null ? null : (new ProposalResource($openProposal))->resolve($request),
        ]);
    }

    /**
     * Creates a batch_release proposal for the given claims, or for every eligible claim (201).
     */
    public function propose(BatchReleaseRequest $request, ProposalService $proposals): JsonResponse
    {
        Gate::authorize(Ability::ApproveBatch->value);

        /** @var User $user */
        $user = $request->user();
        /** @var list<int>|null $claimIds */
        $claimIds = $request->has('claim_ids') ? array_map('intval', (array) $request->input('claim_ids')) : null;

        $proposal = $proposals->proposeBatchRelease($claimIds, $user);

        /**
         * @status 201
         *
         * @body ProposalResource
         */
        return new JsonResponse((new ProposalResource($proposal))->resolve($request), 201);
    }

    /**
     * @param  Collection<int, Claim>  $claims
     * @return array{count: int, total_amount: string, claims: list<array<string, mixed>>}
     */
    private function group(Request $request, Collection $claims): array
    {
        $total = $claims->reduce(fn (string $sum, Claim $claim): string => bcadd($sum, $claim->total_amount, 2), '0');

        return [
            'count' => $claims->count(),
            'total_amount' => Money::normalize($total),
            'claims' => array_values(ClaimResource::collection($claims)->resolve($request)),
        ];
    }
}
