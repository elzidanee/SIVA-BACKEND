<?php

declare(strict_types=1);

namespace App\Agent\Tools;

use App\Agent\Extraction\DocumentExtractor;
use App\Agent\Tools\Contracts\Tool;
use App\Domain\Documents\DocumentDiscrepancies;
use App\Enums\DocStatus;
use App\Models\ClaimDocument;
use RuntimeException;

/**
 * extract_from_document (R0): structured facts from a received document of the run's claim, read
 * by the LLM (with a deterministic fallback), and discrepancies against the claim computed by code.
 * The claim is never changed.
 */
final class ExtractFromDocumentTool implements Tool
{
    public function __construct(private readonly DocumentExtractor $extractor) {}

    public function name(): string
    {
        return 'extract_from_document';
    }

    public function risk(): string
    {
        return 'R0';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'required' => ['claim_id', 'document_id'],
            'additionalProperties' => false,
            'properties' => [
                'claim_id' => ['type' => 'integer', 'minimum' => 1],
                'document_id' => ['type' => 'integer', 'minimum' => 1],
            ],
        ];
    }

    public function outputSchema(): array
    {
        $nullableString = ['type' => ['string', 'null']];

        return [
            'type' => 'object',
            'required' => ['document_id', 'document_type', 'admission_date', 'discharge_date', 'diagnosis_code', 'procedures', 'notes', 'discrepancies', 'source'],
            'properties' => [
                'document_id' => ['type' => 'integer'],
                'document_type' => ['type' => 'string'],
                'admission_date' => $nullableString,
                'discharge_date' => $nullableString,
                'diagnosis_code' => $nullableString,
                'procedures' => ['type' => 'array', 'items' => ['type' => 'string']],
                'notes' => ['type' => 'string', 'maxLength' => 300],
                'discrepancies' => ['type' => 'array', 'items' => [
                    'type' => 'object',
                    'required' => ['field', 'claim_value', 'document_value'],
                ]],
                'source' => ['type' => 'string', 'enum' => ['llm', 'parser']],
            ],
        ];
    }

    public function execute(array $input, ToolContext $ctx): array
    {
        $ctx->assertOwnClaim($input);

        $document = ClaimDocument::query()
            ->where('claim_id', $ctx->claim->id)
            ->whereKey($input['document_id'])
            ->first();

        if ($document === null || $document->status !== DocStatus::Received || $document->content_text === null) {
            throw new RuntimeException('Dokumen tidak ditemukan pada klaim ini atau belum diterima.');
        }

        $extraction = $this->extractor->extract($document, $ctx->run);

        return [
            'document_id' => $document->id,
            'document_type' => $document->type->value,
            ...$extraction->facts,
            'discrepancies' => DocumentDiscrepancies::between($ctx->claim->refresh()->load('lines'), $extraction->facts),
            'source' => $extraction->source,
        ];
    }
}
