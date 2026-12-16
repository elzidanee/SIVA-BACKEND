<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Approval\AuditLog;
use App\Domain\Simulation\HospitalSimulator;
use App\Enums\ClarificationStatus;
use App\Enums\DocStatus;
use App\Models\Claim;
use App\Models\ClaimDocument;
use App\Models\ClarificationRequest;
use App\Models\Proposal;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/**
 * The simulated hospital answers a sent clarification (PRD 10.6 butir 3): the requested documents
 * receive synthetic text and become `received`, the claim version goes up, and the agent run is
 * resumed.
 */
final class SimulateHospitalResponse implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public function __construct(public readonly int $clarificationRequestId) {}

    public function uniqueId(): string
    {
        return (string) $this->clarificationRequestId;
    }

    public function handle(HospitalSimulator $simulator, AuditLog $auditLog): void
    {
        DB::transaction(function () use ($simulator, $auditLog): void {
            $request = ClarificationRequest::query()->whereKey($this->clarificationRequestId)->lockForUpdate()->first();

            if ($request === null || $request->status !== ClarificationStatus::Sent) {
                return;
            }

            /** @var Claim $claim */
            $claim = Claim::query()->whereKey($request->claim_id)->lockForUpdate()->firstOrFail();
            $now = CarbonImmutable::now('UTC');
            $documentIds = [];

            $documents = ClaimDocument::query()
                ->where('claim_id', $claim->id)
                ->whereIn('type', $request->doc_types)
                ->where('status', '!=', DocStatus::Received)
                ->orderBy('id')
                ->get();

            foreach ($documents as $document) {
                $document->forceFill([
                    'status' => DocStatus::Received,
                    'received_at' => $now,
                    'content_text' => $simulator->documentText($claim, $document->type),
                ])->save();
                $documentIds[] = $document->id;
            }

            $claim->version++;
            $claim->save();

            $request->forceFill(['status' => ClarificationStatus::Answered, 'answered_at' => $now])->save();

            $auditLog->append('clarification.answered', 'system', null, 'claim', $claim->id, [
                'clarification_request_id' => $request->id,
                'document_ids' => $documentIds,
                'claim_version' => $claim->version,
            ]);

            $proposal = Proposal::query()->findOrFail($request->proposal_id);

            if ($proposal->created_by_type === 'agent' && $proposal->created_by_id !== null) {
                ResumeAgentRun::dispatch((int) $proposal->created_by_id, $documentIds)->afterCommit();
            }
        });
    }
}
