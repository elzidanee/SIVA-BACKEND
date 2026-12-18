<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Agent\Memo\TemplateMemoWriter;
use App\Agent\Orchestrator\AgentRunStarter;
use App\Domain\Claims\ClaimQuery;
use App\Enums\Ability;
use App\Http\Controllers\Controller;
use App\Http\Requests\ClaimIndexRequest;
use App\Http\Resources\ClaimDetailResource;
use App\Http\Resources\ClaimResource;
use App\Http\Resources\FindingResource;
use App\Http\Resources\PaginatedResponse;
use App\Http\Resources\ProposalResource;
use App\Http\Resources\RunResource;
use App\Models\Claim;
use App\Support\Exceptions\ClaimLockedException;
use App\Support\Exceptions\InvalidTransitionException;
use App\Support\Exceptions\RunAlreadyActiveException;
use App\Support\IsoTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class ClaimController extends Controller
{
    /**
     * Claim queue, sorted by priority by default.
     */
    public function index(ClaimIndexRequest $request, ClaimQuery $claims): JsonResponse
    {
        /** @var array{lane?: string|null, status?: string|null, q?: string|null, sort?: string|null} $filters */
        $filters = $request->safe()->only(['lane', 'status', 'q', 'sort']);

        /** @body array{data: list<ClaimResource>, meta: array{page: int, per_page: int, total: int}} */
        return PaginatedResponse::make(
            $claims->paginate($filters, (int) $request->integer('page', 1), (int) $request->integer('per_page', 20)),
            ClaimResource::class,
            $request,
        );
    }

    /**
     * Claim detail with lines, documents, current findings, latest run, open proposals and decision.
     */
    public function show(Claim $claim): ClaimDetailResource
    {
        return new ClaimDetailResource($claim->load(['provider', 'member', 'decision']));
    }

    /**
     * Current findings with their evidence.
     */
    public function findings(Request $request, Claim $claim): JsonResponse
    {
        $findings = $claim->currentFindings()->orderBy('rule_code')->orderBy('id')->get();

        /** @body array{data: list<FindingResource>} */
        return new JsonResponse(['data' => FindingResource::collection($findings)->resolve($request)]);
    }

    /**
     * The latest memo of the claim, with whether it came from the LLM or the template.
     */
    public function memo(Claim $claim): JsonResponse
    {
        $memo = $claim->memos()->latest('id')->first();

        if ($memo === null) {
            throw new NotFoundHttpException("Klaim #{$claim->id} belum memiliki memo.");
        }

        /**
         * @body array{
         *     id: int, claim_id: int, run_id: int|null, claim_version: int, body_md: string,
         *     validated: bool, source: 'llm'|'template', created_at: string,
         * }
         */
        return new JsonResponse([
            'id' => $memo->id,
            'claim_id' => $memo->claim_id,
            'run_id' => $memo->run_id,
            'claim_version' => $memo->claim_version,
            'body_md' => $memo->body_md,
            'validated' => $memo->validated,
            'source' => str_contains($memo->body_md, TemplateMemoWriter::TEMPLATE_MARKER) ? 'template' : 'llm',
            'created_at' => IsoTime::format($memo->created_at),
        ]);
    }

    /**
     * Every proposal of the claim, newest first.
     */
    public function proposals(Request $request, Claim $claim): JsonResponse
    {
        $proposals = $claim->proposals()->withCount('approvals')->orderByDesc('id')->get();

        /** @body array{data: list<ProposalResource>} */
        return new JsonResponse(['data' => ProposalResource::collection($proposals)->resolve($request)]);
    }

    /**
     * Starts the agent on a claim (202). A cleared lane A claim is reopened for investigation;
     * a second active run is refused with 409 RUN_ALREADY_ACTIVE.
     *
     * @throws RunAlreadyActiveException
     * @throws InvalidTransitionException
     * @throws ClaimLockedException
     */
    public function startRun(Request $request, Claim $claim, AgentRunStarter $starter): JsonResponse
    {
        Gate::authorize(Ability::RunAgent->value);

        $run = $starter->start($claim);

        /**
         * @status 202
         *
         * @body RunResource
         */
        return new JsonResponse((new RunResource($run->refresh()))->resolve($request), 202);
    }
}
