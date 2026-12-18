<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\ProposalStatus;
use App\Models\AgentRun;
use App\Models\Claim;
use App\Models\ClaimDocument;
use App\Models\ClaimLine;
use App\Support\IsoTime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Claim detail (PRD 14.2): claim, lines, documents, current findings, latest run, open proposals
 * and the decision.
 *
 * @mixin Claim
 */
final class ClaimDetailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var AgentRun|null $latestRun */
        $latestRun = $this->runs()->latest('id')->first();
        $decision = $this->decision;

        return [
            ...(new ClaimResource($this->resource))->toArray($request),
            'member' => ['id' => $this->member->id, 'pseudo_id' => $this->member->pseudo_id],
            'lines' => $this->lines()->orderBy('id')->get()->map(fn (ClaimLine $line): array => [
                'id' => $line->id,
                'item_code' => $line->item_code,
                'category' => $line->category->value,
                'description' => $line->description,
                'qty' => $line->qty,
                'unit_price' => $line->unit_price,
                'amount' => $line->amount,
                'performed_at' => IsoTime::format($line->performed_at),
            ])->all(),
            'documents' => $this->documents()->orderBy('id')->get()->map(fn (ClaimDocument $document): array => [
                'id' => $document->id,
                'type' => $document->type->value,
                'status' => $document->status->value,
                'content_text' => $document->content_text,
                'received_at' => IsoTime::format($document->received_at),
            ])->all(),
            /** @var list<FindingResource> Temuan untuk versi klaim saat ini. */
            'findings' => FindingResource::collection($this->currentFindings()->orderBy('rule_code')->orderBy('id')->get())->resolve($request),
            'latest_run' => $latestRun === null ? null : [
                'id' => $latestRun->id,
                'status' => $latestRun->status->value,
                'step_count' => $latestRun->step_count,
                'max_steps' => $latestRun->max_steps,
                'started_at' => IsoTime::format($latestRun->started_at),
                'ended_at' => IsoTime::format($latestRun->ended_at),
            ],
            /** @var list<ProposalResource> Proposal yang masih `proposed`; tombol aksi di UI berasal dari sini. */
            'open_proposals' => ProposalResource::collection(
                $this->proposals()->where('status', ProposalStatus::Proposed)->orderBy('id')->get(),
            )->resolve($request),
            /** @var DecisionResource|null */
            'decision' => $decision === null ? null : (new DecisionResource($decision))->resolve($request),
        ];
    }
}
