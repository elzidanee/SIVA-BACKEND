<?php

declare(strict_types=1);

namespace App\Agent\Tools;

use App\Agent\Clarification\ClarificationDrafter;
use App\Agent\Tools\Contracts\Tool;
use App\Approval\ProposalService;
use App\Domain\Claims\RequiredDocuments;
use App\Enums\DocType;
use RuntimeException;

/**
 * request_clarification (R2): proposes asking the hospital for missing required documents. Only a
 * proposal is created; nothing is sent until a person approves it (PRD 10.6).
 */
final class RequestClarificationTool implements Tool
{
    public function __construct(
        private readonly ProposalService $proposals,
        private readonly ClarificationDrafter $drafter,
    ) {}

    public function name(): string
    {
        return 'request_clarification';
    }

    public function risk(): string
    {
        return 'R2';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['claim_id', 'doc_types'],
            'additionalProperties' => false,
            'properties' => [
                'claim_id' => ['type' => 'integer', 'minimum' => 1],
                'doc_types' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 4, 'items' => [
                    'type' => 'string',
                    'enum' => array_map(fn (DocType $type): string => $type->value, DocType::cases()),
                ]],
            ],
        ];
    }

    public function outputSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['proposal_id'],
            'properties' => ['proposal_id' => ['type' => 'integer']],
        ];
    }

    public function execute(array $input, ToolContext $ctx): array
    {
        $ctx->assertOwnClaim($input);
        $claim = $ctx->claim->refresh()->load(['lines', 'documents']);

        if ($ctx->run->clarification_cycles >= (int) config('siva.agent.max_clarification_cycles')) {
            throw new RuntimeException('Batas siklus klarifikasi sudah tercapai.');
        }

        $missing = RequiredDocuments::missing($claim);
        $requested = array_map(fn (string $type): DocType => DocType::from($type), array_values(array_unique($input['doc_types'])));
        $notMissing = array_filter($requested, fn (DocType $type): bool => ! in_array($type, $missing, true));

        if ($notMissing !== []) {
            throw new RuntimeException('Hanya dokumen wajib yang belum diterima yang boleh diminta.');
        }

        $message = $this->drafter->draft($claim, $requested, $ctx->run);
        $proposal = $this->proposals->proposeClarification($claim, $requested, $message, 'agent', $ctx->run->id);

        return ['proposal_id' => $proposal->id];
    }
}
