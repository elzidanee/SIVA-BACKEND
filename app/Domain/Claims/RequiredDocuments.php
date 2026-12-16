<?php

declare(strict_types=1);

namespace App\Domain\Claims;

use App\Enums\DocStatus;
use App\Enums\DocType;
use App\Enums\LineCategory;
use App\Models\Claim;
use App\Models\ClaimLine;

/**
 * Which documents a claim must have (PRD 9.2 R09): a medical resume always, and supporting
 * examination results when the claim bills a `penunjang` line.
 */
final class RequiredDocuments
{
    /**
     * @param  iterable<ClaimLine|array{category: LineCategory|string}>  $lines
     * @return list<DocType>
     */
    public static function forLines(iterable $lines): array
    {
        $required = [DocType::ResumeMedis];

        foreach ($lines as $line) {
            $category = $line instanceof ClaimLine ? $line->category : LineCategory::from(
                $line['category'] instanceof LineCategory ? $line['category']->value : $line['category'],
            );

            if ($category === LineCategory::Penunjang) {
                $required[] = DocType::HasilPenunjang;
                break;
            }
        }

        return $required;
    }

    /**
     * Required document types without a received document.
     *
     * @return list<DocType>
     */
    public static function missing(Claim $claim): array
    {
        $claim->loadMissing(['lines', 'documents']);

        $received = $claim->documents
            ->filter(fn ($document): bool => $document->status === DocStatus::Received)
            ->map(fn ($document): DocType => $document->type)
            ->all();

        return array_values(array_filter(
            self::forLines($claim->lines),
            fn (DocType $type): bool => ! in_array($type, $received, true),
        ));
    }
}
