<?php

declare(strict_types=1);

namespace App\Domain\Rules\Rules;

use App\Domain\Claims\RequiredDocuments;
use App\Domain\Rules\Contracts\Rule;
use App\Domain\Rules\RuleContext;
use App\Domain\Rules\RuleFinding;
use App\Enums\DocType;

/**
 * R09 Dokumen tidak lengkap: a required document is not received. Missing medical resume → 3,
 * missing supporting examination results → 2 (the maximum applies).
 */
final class IncompleteDocumentsRule implements Rule
{
    public function code(): string
    {
        return 'R09';
    }

    public function evaluate(RuleContext $ctx): ?RuleFinding
    {
        $missing = RequiredDocuments::missing($ctx->claim);

        if ($missing === []) {
            return null;
        }

        $severity = in_array(DocType::ResumeMedis, $missing, true)
            ? (int) $ctx->param('R09', 'severity_resume_medis', 3)
            : (int) $ctx->param('R09', 'severity_hasil_penunjang', 2);

        $missingTypes = array_map(fn (DocType $type): string => $type->value, $missing);
        $refs = $ctx->claim->documents
            ->filter(fn ($document): bool => in_array($document->type, $missing, true))
            ->sortBy('id')
            ->map(fn ($document): array => [
                'document_id' => $document->id,
                'type' => $document->type->value,
                'status' => $document->status->value,
            ])
            ->values()
            ->all();

        return RuleFinding::make(
            'R09',
            $severity,
            'Dokumen wajib belum diterima: '.implode(', ', $missingTypes).'. Klaim perlu dilengkapi sebelum diajukan.',
            refs: $refs,
            values: ['missing_doc_types' => $missingTypes],
        );
    }
}
