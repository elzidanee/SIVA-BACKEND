<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Claims\ClaimQuery;
use App\Http\Controllers\Controller;
use App\Http\Requests\ClaimIndexRequest;
use App\Http\Resources\ClaimDetailResource;
use App\Http\Resources\ClaimResource;
use App\Http\Resources\FindingResource;
use App\Http\Resources\PaginatedResponse;
use App\Models\Claim;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ClaimController extends Controller
{
    /**
     * Claim queue, sorted by priority by default.
     */
    public function index(ClaimIndexRequest $request, ClaimQuery $claims): JsonResponse
    {
        /** @var array{lane?: string|null, status?: string|null, q?: string|null, sort?: string|null} $filters */
        $filters = $request->safe()->only(['lane', 'status', 'q', 'sort']);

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

        return new JsonResponse(['data' => FindingResource::collection($findings)->resolve($request)]);
    }
}
